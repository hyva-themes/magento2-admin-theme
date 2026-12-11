<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Customer;

use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Hyva\AdminCompatibility\Model\Grid\LegacyGrid;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayout;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Magento\Backend\Block\Widget\Form as WidgetForm;
use Magento\Backend\Block\Widget\Grid;
use Magento\Customer\Controller\RegistryConstants;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Layout\Data\StructureFactory;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Layout\ProcessorInterface;
use Magento\Framework\View\LayoutInterface;

/**
 * Customer edit tabs that modules declare as an htmlContent block of customer_form, built from their own blocks.
 *
 * Each section in di.xml names the tab block the UI component declares and the parts its content is made of, in
 * order: a grid shown as a static table, a widget form whose fields post with the customer save as Magento's form
 * does, and at most one grid that pages and filters. A section is offered only when its tab block would show it
 * (canShowTab/isHidden), and anything in its layouts the declaration does not name keeps the original page.
 */
class LegacySections
{
    public const PROOF = 'hyva_admin_customer_section';

    public function __construct(
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly StructureFactory $structures,
        private readonly LegacyGrid $grid,
        private readonly LegacyFields $fields,
        private readonly Registry $registry,
        private readonly AuthorizationInterface $authorization,
        private readonly ObjectManagerInterface $objects,
        private readonly array $sections = [],
        private readonly array $overview = []
    ) {
    }

    /**
     * The UI component children the sections account for.
     */
    public function contents(): array
    {
        return array_values(array_filter(array_map(
            static fn (mixed $section): ?string => is_array($section) && is_string($section['content'] ?? null)
                ? $section['content'] : null,
            $this->sections
        )));
    }

    public function section(string $view): ?array
    {
        $section = $this->sections[$view] ?? null;
        return is_array($section) ? $section : null;
    }

    /**
     * Tabs the original form would show: view => [label, after]. Null when a declared content no longer matches.
     */
    public function tabs(array $declaration, ThemeInterface $theme, int $id): ?array
    {
        return $this->withCustomer($id, function () use ($declaration, $theme, $id): ?array {
            $tabs = [];
            foreach ($this->sections as $view => $section) {
                if (!is_array($section) || !isset($declaration['children'][$section['content'] ?? ''])) {
                    continue;
                }
                $tab = $this->tabBlock($declaration, $section, $theme);
                if ($tab === null) {
                    return null;
                }
                if ($id && $this->shows($tab[0], $section)) {
                    $tabs[$view] = ['label' => __((string) $section['label']), 'after' => (string) ($section['after'] ?? '')];
                }
            }

            return $tabs;
        });
    }

    /**
     * The parts of one section view, or null when one of them cannot be shown natively.
     */
    public function prepare(Http $request, ThemeInterface $theme, array $declaration, int $id, string $view): ?array
    {
        $section = $this->section($view);
        if ($section === null || !$id) {
            return null;
        }

        return $this->withCustomer($id, function () use ($request, $theme, $declaration, $id, $view, $section): ?array {
            $tab = $this->tabBlock($declaration, $section, $theme);
            if ($tab === null || !$this->shows($tab[0], $section)) {
                return null;
            }
            $layouts = ['' => $tab[1]];
            $parts = [];
            $grid = null;
            $hidden = [];
            foreach ((array) ($section['parts'] ?? []) as $name => $part) {
                $block = is_array($part) ? $this->locate($layouts, $section, $part, $theme) : null;
                if ($block === null) {
                    return null;
                }
                $title = isset($part['title']) ? (string) __((string) $part['title']) : '';
                switch ($part['type'] ?? null) {
                    case 'table':
                        $table = $this->table($block, $request, $part);
                        if ($table === null) {
                            return null;
                        }
                        $parts[] = ['type' => 'table', 'name' => (string) $name, 'title' => $title, 'grid' => $table];
                        break;
                    case 'fields':
                        $fields = $this->formFields($block, $part);
                        if ($fields === null) {
                            return null;
                        }
                        $parts[] = ['type' => 'fields', 'name' => (string) $name, 'title' => $title] + $fields;
                        break;
                    case 'grid':
                        if ($grid !== null || !$block instanceof Grid) {
                            return null;
                        }
                        $block->setUseAjax(false)->setData('row_link_label', __((string) ($part['rowLinkLabel'] ?? 'View')));
                        $params = ['id' => $id, Activity::VIEW => $view];
                        $prepared = $this->grid->prepare($block, $request, $params);
                        if ($prepared === null || !$this->requiredValues($block, $part)) {
                            return null;
                        }
                        $grid = $prepared + ['routeParams' => $params, 'state' => [],
                            'primaryColumn' => (string) ($part['primary'] ?? '')];
                        $parts[] = ['type' => 'grid', 'name' => (string) $name, 'title' => $title];
                        break;
                    default:
                        return null;
                }
            }
            if (!$parts) {
                return null;
            }
            $editable = array_filter($parts, static fn (array $part): bool => $part['type'] === 'fields');

            return [
                'section' => ['view' => $view, 'parts' => $parts, 'editable' => (bool) $editable],
                'grid' => $grid ?? [],
            ];
        });
    }

    /**
     * The tables modules add to the Customer View tab (customer_edit_tab_view in customer_index_edit), in page order,
     * each read from the section part that shows the same grid. Null when the tab holds anything the overview
     * declaration in di.xml does not name.
     */
    public function overview(Http $request, ThemeInterface $theme, array $declaration, int $id): ?array
    {
        $names = $this->overviewBlocks($theme);
        if ($names === null || !$id) {
            return $names === null ? null : [];
        }

        return $this->withCustomer($id, function () use ($request, $theme, $declaration, $names): ?array {
            $tables = [];
            foreach ($names as $name) {
                $entry = $this->overview[$name];
                $resource = (string) ($entry['resource'] ?? '');
                if ($resource !== '' && !$this->authorization->isAllowed($resource)) {
                    // The block leaves out its grid without the resource.
                    continue;
                }
                $section = $this->section((string) ($entry['section'] ?? ''));
                $part = $section['parts'][$entry['part'] ?? ''] ?? null;
                if (!is_array($part) || ($part['type'] ?? null) !== 'table') {
                    return null;
                }
                $layouts = [];
                if ((string) ($part['handle'] ?? $section['handle'] ?? '') === '') {
                    $tab = $this->tabBlock($declaration, $section, $theme);
                    if ($tab === null) {
                        return null;
                    }
                    $layouts[''] = $tab[1];
                }
                $block = $this->locate($layouts, $section, $part, $theme);
                $table = $block ? $this->table($block, $request, $part) : null;
                if ($table === null) {
                    return null;
                }
                $tables[] = [
                    'type' => 'table',
                    'name' => (string) preg_replace('/[^a-z0-9_-]/i', '-', $name),
                    'title' => isset($part['title']) ? (string) __((string) $part['title']) : '',
                    'grid' => $table,
                ];
            }

            return $tables;
        });
    }

    /**
     * The field values every customer save posts for the sections shown, as Magento's single form posts the untouched
     * fields of each tab: name => value (a list for repeated names).
     */
    public function carried(array $declaration, ThemeInterface $theme, int $id, ?string $except = null): ?array
    {
        if (!$id) {
            return [];
        }

        return $this->withCustomer($id, function () use ($declaration, $theme, $except): ?array {
            $values = [];
            foreach ($this->sections as $view => $section) {
                if ($view === $except || !is_array($section) || !isset($declaration['children'][$section['content'] ?? ''])
                    || !array_filter((array) ($section['parts'] ?? []), static fn ($part): bool =>
                        is_array($part) && ($part['type'] ?? null) === 'fields')
                ) {
                    continue;
                }
                $tab = $this->tabBlock($declaration, $section, $theme);
                if ($tab === null) {
                    return null;
                }
                if (!$this->shows($tab[0], $section)) {
                    continue;
                }
                $layouts = ['' => $tab[1]];
                foreach ((array) $section['parts'] as $part) {
                    if (!is_array($part) || ($part['type'] ?? null) !== 'fields') {
                        continue;
                    }
                    $block = $this->locate($layouts, $section, $part, $theme);
                    $fields = $block ? $this->formFields($block, $part) : null;
                    if ($fields === null) {
                        return null;
                    }
                    foreach (self::posted($fields['fields']) as $name => $value) {
                        $values[$name] = $value;
                    }
                }
            }

            return $values;
        });
    }

    /**
     * The values Magento's customer form posts for untouched fields of a tab: every field, disabled or not, with a box
     * as 1 or 0 (Magento_Ui/js/form/form collects data-form-part fields that way).
     */
    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Preserve the helper API for converting prepared field values.
    public static function posted(array $fields): array
    {
        $values = [];
        foreach ($fields as $field) {
            $values[$field['name']] = (string) $field['value'];
        }

        return $values;
    }

    /**
     * Post groups (for example reward or customerbalance) the section forms send. With $permitted, only the groups of
     * sections whose resource the user holds: the others are not shown, so no native form carries their fields.
     */
    public function groups(bool $permitted = false): array
    {
        $groups = [];
        foreach ($this->sections as $section) {
            $resource = is_array($section) ? (string) ($section['resource'] ?? '') : '';
            if ($permitted && $resource !== '' && !$this->authorization->isAllowed($resource)) {
                continue;
            }
            foreach ((array) ($section['parts'] ?? []) as $part) {
                if (is_array($part) && ($part['type'] ?? null) === 'fields' && is_string($part['group'] ?? null)) {
                    $groups[] = $part['group'];
                }
            }
        }

        return array_values(array_unique($groups));
    }

    /**
     * Whether the section groups in a post are ones this user's forms send (a section the user may not open posts
     * nothing), as flat lists of field values, the way the native forms post them.
     */
    public function validGroups(array $post): bool
    {
        $permitted = $this->groups(true);
        foreach ($this->groups() as $group) {
            if (!array_key_exists($group, $post)) {
                continue;
            }
            if (!in_array($group, $permitted, true) || !is_array($post[$group])) {
                return false;
            }
            foreach ($post[$group] as $name => $value) {
                if (!is_string($name) || !preg_match('/\A[a-z][a-z0-9_]*\z/', $name) || !is_string($value)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Names of the blocks modules add to customer_edit_tab_view, in the order the page shows them.
     */
    private function overviewBlocks(ThemeInterface $theme): ?array
    {
        $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_customer_overview']);
        $update->load(['customer_index_edit']);
        $xml = $update->asSimplexml();
        $tab = 'customer_edit_tab_view';
        if ($xml->xpath(sprintf('//block[@name="%1$s"] | //move[@destination="%1$s"] | //move[@element="%1$s"]', $tab))) {
            return null;
        }
        $first = $last = [];
        foreach ($xml->xpath(sprintf('//referenceBlock[@name="%s"]', $tab)) ?: [] as $reference) {
            if (count($reference->attributes()) !== 1) {
                return null;
            }
            foreach ($reference->children() as $child) {
                $name = (string) $child['name'];
                $entry = $this->overview[$name] ?? null;
                $after = isset($child['after']) ? (string) $child['after'] : null;
                if ($child->getName() !== 'block' || !is_array($entry) || isset($child['before']) || count($child->children())
                    || (string) $child['class'] !== (string) ($entry['class'] ?? '')
                    || (string) ($child['template'] ?? '') !== (string) ($entry['template'] ?? '')
                    || ($after !== null && $after !== 'personal_info') || isset($first[$name]) || isset($last[$name])
                ) {
                    return null;
                }
                if ($after === null) {
                    $last[$name] = $name;
                } else {
                    $first[$name] = $name;
                }
            }
        }

        return array_values($first + $last);
    }

    /**
     * @return array{0: AbstractBlock, 1: LegacyLayout}|null
     */
    private function tabBlock(array $declaration, array $section, ThemeInterface $theme): ?array
    {
        $block = $declaration['children'][$section['content']]['arguments']['block'] ?? [];
        $name = (string) ($section['block'] ?? '');
        if (($block['name'] ?? null) !== $name || !is_string($block['layout'] ?? null)) {
            return null;
        }
        $xml = simplexml_load_string($block['layout'], options: LIBXML_NONET);
        $element = $xml ? $xml->xpath('./block') : [];
        if (count($element) !== 1 || (string) $element[0]['name'] !== $name
            || (string) $element[0]['class'] !== (string) ($section['class'] ?? '')
        ) {
            return null;
        }
        $children = [];
        foreach ($element[0]->xpath('./block') as $child) {
            $children[] = (string) $child['name'];
        }
        if ($children !== array_values((array) ($section['children'] ?? []))) {
            return null;
        }
        $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_customer_tab_' . $name]);
        // The handle only keys the layout cache, which would otherwise share one structure between all tab blocks.
        $update->addHandle('hyva_admin_customer_tab_' . $name);
        $update->addUpdate((string) $element[0]->asXML());
        $layout = $this->layouts->create(['cacheable' => false, 'structure' => $this->structures->create()]);
        $layout->prepare($update);
        $tab = $layout->getBlock($name);

        return $this->matches($tab, (string) $section['class']) ? [$tab, $layout] : null;
    }

    private function shows(AbstractBlock $tab, array $section): bool
    {
        $resource = (string) ($section['resource'] ?? '');
        if ($resource !== '' && !$this->authorization->isAllowed($resource)) {
            return false;
        }
        if (method_exists($tab, 'canShowTab') && !$tab->canShowTab()) {
            return false;
        }

        return !method_exists($tab, 'isHidden') || !$tab->isHidden();
    }

    private function locate(array &$layouts, array $section, array $part, ThemeInterface $theme): ?AbstractBlock
    {
        $handle = (string) ($part['handle'] ?? $section['handle'] ?? '');
        if (!isset($layouts[$handle])) {
            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_customer_' . $handle]);
            $update->load([$handle]);
            $layout = $this->layouts->create(['cacheable' => false, 'structure' => $this->structures->create()]);
            $layout->prepare($update);
            $root = $part['root'] ?? $section['root'] ?? null;
            if (!is_array($root) || $this->rootNames($layout, $update) !== array_values($root)) {
                return null;
            }
            $layouts[$handle] = $layout;
        }
        /** @var LayoutInterface $layout */
        $layout = $layouts[$handle];
        $block = $layout->getBlock((string) ($part['block'] ?? ''));
        $wrapper = $part['wrapper'] ?? null;
        if (is_array($wrapper)) {
            if (!$this->matches($block, (string) ($wrapper['class'] ?? ''))
                || (isset($wrapper['template']) && $block->getTemplate() !== $wrapper['template'])
            ) {
                return null;
            }
            $aliases = array_values((array) ($wrapper['children'] ?? []));
            if (count($layout->getChildNames($block->getNameInLayout())) !== count($aliases)) {
                return null;
            }
            foreach ((array) ($wrapper['empty'] ?? []) as $method) {
                if (!method_exists($block, $method) || (string) $block->$method() !== '') {
                    return null;
                }
            }
            foreach ($aliases as $alias) {
                if (!$block->getChildBlock($alias)) {
                    return null;
                }
            }
            $path = array_values((array) ($part['path'] ?? []));
            foreach ($path as $alias) {
                $block = $block instanceof AbstractBlock ? $block->getChildBlock($alias) : null;
            }
        }

        return $this->matches($block, (string) ($part['class'] ?? '')) ? $block : null;
    }

    private function table(AbstractBlock $block, Http $request, array $part): ?array
    {
        if (!$block instanceof Grid || $block->getPagerVisibility()) {
            return null;
        }
        // Keep the section's own grid paging and filters away from the table.
        $prefix = 'hyva_' . $block->getId() . '_';
        $block->setVarNameFilter($prefix . 'filter')->setVarNameSort($prefix . 'sort')->setVarNameDir($prefix . 'dir')
            ->setVarNamePage($prefix . 'page')->setVarNameLimit($prefix . 'limit');
        $block->setUseAjax(false);
        if (!$block instanceof Grid\Extended && $block->getCollection() === null) {
            // Some plain grids create their collection only while rendering.
            $block->getPreparedCollection();
        }
        $prepared = $this->grid->prepare($block, $request);
        if ($prepared === null || $prepared['filters'] || $prepared['bulk'] || !$this->requiredValues($block, $part)
            || array_filter($prepared['columns'], static fn (array $column): bool => !empty($column['sortable']))
        ) {
            return null;
        }

        return $prepared + ['primaryColumn' => (string) ($part['primary'] ?? '')];
    }

    private function requiredValues(Grid $grid, array $part): bool
    {
        $required = (array) ($part['required'] ?? []);
        if (!$required) {
            return true;
        }
        foreach ($grid->getCollection() as $item) {
            foreach ($required as $field) {
                if ($item->getData($field) === null) {
                    return false;
                }
            }
        }

        return true;
    }

    private function formFields(AbstractBlock $block, array $part): ?array
    {
        $group = (string) ($part['group'] ?? '');
        if (!$block instanceof WidgetForm || $group === '' || !preg_match('/\A[a-z][a-z0-9_]*\z/', $group)) {
            return null;
        }
        // Prepare the form without rendering it: rendering adds presentation classes to its elements.
        $template = $block->getTemplate();
        $block->setTemplate('')->toHtml();
        $block->setTemplate($template);
        $form = $block->getForm();
        $adapter = $part['adapter'] ?? null;
        $translated = is_string($adapter) && $adapter !== ''
            ? $this->objects->get($adapter)->translate($block)
            : ($form ? $this->fields->translate($form) : null);
        if ($translated === null || !empty($translated['hidden'])) {
            return null;
        }
        $groups = [];
        $fields = [];
        foreach ($translated['groups'] as $fieldset) {
            $entries = [];
            foreach ($fieldset['fields'] as $field) {
                if (!str_starts_with((string) ($field['name'] ?? ''), $group . '[')
                    || !in_array($field['type'] ?? '', ['text', 'select', 'checkbox', 'textarea'], true)
                ) {
                    return null;
                }
                if ($field['type'] === 'checkbox') {
                    // Magento's customer form posts these fields itself (data-form-part): a box as 1 or 0.
                    $element = $form?->getElement(substr((string) $field['id'], strlen('legacy-form-')));
                    if ($element === null) {
                        return null;
                    }
                    $field['valueMap'] = ['true' => '1', 'false' => '0'];
                    $field['value'] = $element->getChecked() ? '1' : '0';
                    unset($field['omitUnchecked']);
                }
                $field['id'] = 'hyva-customer-' . $group . '-' . preg_replace('/[^a-z0-9_-]/i', '-', $field['name']);
                $entries[] = $field;
                $fields[] = $field;
            }
            $groups[] = ['label' => $fieldset['label'], 'fields' => $entries] + array_diff_key($fieldset, ['fields' => 1]);
        }

        return ['groups' => $groups, 'fields' => $fields, 'group' => $group, 'behavior' => $translated['behavior'] ?? null];
    }

    private function withCustomer(int $id, callable $callback): mixed
    {
        $key = RegistryConstants::CURRENT_CUSTOMER_ID;
        $original = $this->registry->registry($key);
        if ($original !== null && (int) $original !== $id) {
            return null;
        }
        if ($original === null && $id) {
            $this->registry->register($key, $id);
        }
        try {
            return $callback();
        } finally {
            if ($original === null && $id) {
                $this->registry->unregister($key);
            }
        }
    }

    /**
     * The elements a handle puts on the page: the children of root, or the top-level elements of a generic layout.
     */
    private function rootNames(LayoutInterface $layout, ProcessorInterface $update): array
    {
        if ($layout->hasElement('root')) {
            return array_values($layout->getChildNames('root'));
        }
        $names = [];
        foreach ($update->asSimplexml()->xpath('/layout/block | /layout/container') ?: [] as $element) {
            $names[] = (string) $element['name'];
        }

        return $names;
    }

    private function matches(mixed $block, string $class): bool
    {
        return $class !== '' && is_object($block) && in_array($block::class, [$class, $class . '\\Interceptor'], true);
    }
}
