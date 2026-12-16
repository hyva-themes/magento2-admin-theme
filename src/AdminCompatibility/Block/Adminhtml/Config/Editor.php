<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Block\Adminhtml\Config;

use Hyva\AdminCompatibility\Model\Config\PaymentSection;
use Hyva\AdminCompatibility\Model\Config\SectionDraft;
use Hyva\AdminCompatibility\Model\Config\SectionForm;
use Hyva\AdminCompatibility\Model\Routing\LegacyFrame;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Backend\Block\Store\Switcher;
use Magento\Backend\Block\Template;
use Magento\Backend\Model\Auth\Session;
use Magento\Config\Model\Config\Structure;
use Magento\Framework\View\Element\AbstractBlock;

class Editor extends Template
{
    private const EDIT = 'adminhtml/system_config/edit';
    /** A section's first top-level groups always show open; past them, frames start closed (Payment Methods). */
    public const OPEN_FRAMES = 10;
    private const HELP_TAGS =['a', 'b', 'br', 'code', 'em', 'i', 'li', 'ol', 'p', 'small', 'strong', 'ul'];

    public function __construct(
        Template\Context $context,
        private readonly SectionForm $sectionForm,
        private readonly Structure $structure,
        private readonly Session $authSession,
        private readonly SectionDraft $drafts,
        private readonly FallbackDiagnostics $diagnostics,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getSectionForm(): ?array
    {
        $section = $this->sectionForm->get($this->getSectionId(), true);
        if ($section === null) {
            return null;
        }
        $field = $this->getChildBlock('field');
        if (!$field) {
            $this->diagnostics->record('config-missing-control-block', [
                'section' => $section['preparedId'], 'block' => 'field',
            ]);
            return null;
        }

        if (!$this->hasFieldControls($field, $section['groups'])) {
            return null;
        }
        $section = $this->drafts->prepare(
            $section,
            $this->getRequest()->getQueryValue(SectionDraft::FLOW),
            $this->getRequest()->getQueryValue(SectionDraft::DISCARD)
        );

        // A recovered draft's values may show or hide other fields and rows.
        return isset($section['discardQuery']) ? $this->sectionForm->judgeDependencies($section) : $section;
    }

    private function hasFieldControls(AbstractBlock $field, array $items): bool
    {
        foreach ($items as $item) {
            if ($item['kind'] === 'group') {
                if (!$this->hasFieldControls($field, $item['items'])) {
                    return false;
                }
                continue;
            }
            $alias = $item['controlBlock'] ?? null;
            $control = $alias === null ? null : $field->getChildBlock($alias);
            if (($item['type'] === 'action' || $alias !== null) && !$control) {
                $this->diagnostics->record('config-missing-control-block', [
                    'path' => $item['configPath'] ?? $item['id'] ?? '',
                    'fieldType' => $item['type'],
                    'block' => $alias ?? '',
                ]);
                return false;
            }
            foreach ($item['columns'] ?? [] as $column) {
                if (isset($column['controlBlock']) && !$control?->getChildBlock($column['controlBlock'])) {
                    $this->diagnostics->record('config-missing-control-block', [
                        'path' => $item['configPath'] ?? $item['id'] ?? '',
                        'block' => $column['controlBlock'],
                    ]);
                    return false;
                }
            }
        }

        return true;
    }

    public function getSections(): array
    {
        $tabs = [];
        $scope = $this->getScopeParameters();
        foreach ($this->structure->getTabs() as $tab) {
            $links = [];
            foreach ($tab->getChildren() as $section) {
                $id = $section->getId();
                $links[] = [
                    'id' => (string) $id,
                    'label' => $section->getLabel(),
                    'url' => $this->getUrl(self::EDIT, ['section' => $id] + $scope),
                    'current' => $id === $this->getSectionId(),
                ];
            }
            if ($links) {
                $tabs[] = [
                    'id' => (string) $tab->getId(),
                    'label' => $tab->getLabel(),
                    'brand' => self::getTabBrand((string) $tab->getId(), (string) $tab->getClass()),
                    'links' => $links,
                    'current' => in_array(true, array_column($links, 'current'), true),
                ];
            }
        }

        return $tabs;
    }

    /**
     * The mark a tab carries in the section list, only where Magento shows a brand today: a tab with a CSS class of
     * its own (how an extension puts its logo there). Hyvä's own tabs get the Hyvä mark, any other a letter tile.
     *
     * @return string|null 'hyva', 'letter' or null for no mark.
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Shared stateless helper.
    public static function getTabBrand(string $id, string $class): ?string
    {
        if (trim($class) === '') {
            return null;
        }

        return stripos($class . ' ' . $id, 'hyva') !== false ? 'hyva' : 'letter';
    }

    /**
     * A group's on/off switch, for the section index and the folded list (Payment Methods' methods): a Yes/No (or
     * Enable/Disable) field of the group itself whose path ends in active or enabled. Null when it has none.
     *
     * @return array{id: string, on: bool}|null
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Shared stateless helper.
    public static function getGroupSwitch(array $group): ?array
    {
        foreach ($group['items'] ?? [] as $item) {
            if (($item['kind'] ?? '') !== 'field' || ($item['type'] ?? '') !== 'select') {
                continue;
            }
            $path = explode('/', (string) ($item['configPath'] ?? ''));
            if (!in_array(end($path), ['active', 'enabled', 'enable'], true)) {
                continue;
            }
            $values = [];
            foreach ((array) ($item['options'] ?? []) as $key => $option) {
                $value = is_array($option) ? ($option['value'] ?? null) : $key;
                if (is_scalar($value)) {
                    $values[] = (string) $value;
                }
            }
            sort($values);
            if ($values !== ['0', '1']) {
                continue;
            }
            $value = $item['value'] ?? null;

            return ['id' => (string) $item['id'], 'on' => $value === true || (string) $value === '1'];
        }

        return null;
    }

    /** The tab (group of sections) the current section is listed under, for the page header's lead. */
    public function getTabLabel(array $tabs): string
    {
        foreach ($tabs as $tab) {
            if ($tab['current']) {
                return (string) $tab['label'];
            }
        }

        return '';
    }

    /**
     * The settings a section form shows: every labelled field but hidden inputs, headings and actions, in nested groups
     * too, whether or not its dependencies show it now. A button (Validate VAT Number) or a field without a label is
     * not a setting.
     */
    public function countSettings(array $items): int
    {
        $count = 0;
        foreach ($items as $item) {
            if (($item['kind'] ?? '') === 'group') {
                $count += $this->countSettings($item['items']);
            } elseif (!in_array($item['type'] ?? '', ['hidden', 'heading', 'action'], true)
                && trim((string) ($item['label'] ?? '')) !== ''
            ) {
                $count++;
            }
        }

        return $count;
    }

    public function getScopeUrls(Switcher $switcher): array
    {
        $scope = $this->getScopeParameters();
        $section = ['section' => $this->getSectionId()];
        $groups = [];
        foreach ($switcher->getWebsites() as $website) {
            $options = [];
            foreach ($switcher->getStoreGroups($website) as $group) {
                foreach ($switcher->getStores($group) as $store) {
                    $options[] = [
                        'level' => 'view',
                        'id' => (int) $store->getId(),
                        'label' => $store->getName(),
                        'url' => $this->getUrl(self::EDIT, $section + ['store' => $store->getId()]),
                        'current' => in_array($scope['store'] ?? '', [(string) $store->getId(), $store->getCode()], true),
                    ];
                }
            }
            if ($options && $switcher->isWebsiteSwitchEnabled()) {
                array_unshift($options, [
                    'level' => 'website',
                    'id' => (int) $website->getId(),
                    'label' => __('Website %1', $website->getName()),
                    'url' => $this->getUrl(self::EDIT, $section + ['website' => $website->getId()]),
                    'current' => !isset($scope['store']) && in_array(
                        $scope['website'] ?? '',
                        [(string) $website->getId(), $website->getCode()],
                        true
                    ),
                ]);
            }
            if ($options) {
                $groups[] = ['label' => $website->getName(), 'options' => $options];
            }
        }

        return [
            'default' => $switcher->hasDefaultOption() ? [
                'url' => $this->getUrl(self::EDIT, $section),
                'current' => !$scope,
            ] : null,
            'groups' => $groups,
        ];
    }

    public function getSaveUrl(array $query = []): string
    {
        return $this->getUrl('adminhtml/system_config/save', ['section' => $this->getSectionId()]
            + $this->getScopeParameters() + $this->getCountryParameters() + ['_query' => $query]);
    }

    public function getDraftDiscardUrl(array $query): string
    {
        return $this->getUrl(self::EDIT, ['section' => $this->getSectionId(), '_query' => $query]
            + $this->getScopeParameters() + $this->getCountryParameters());
    }

    /**
     * Where a setting set at a wider scope (LockedRows) can be changed: this section at the default or at the store
     * view's website, at the setting.
     */
    public function getLockedRowUrl(array $row): string
    {
        return $this->getUrl(self::EDIT, ['section' => $this->getSectionId()]
            + ($row['website'] !== null ? ['website' => $row['website']] : [])
            + $this->getCountryParameters()) . '#' . rawurlencode((string) $row['id']);
    }

    public function getGroupStateUrl(): string
    {
        return $this->getUrl('adminhtml/system_config/state', ['section' => $this->getSectionId()]
            + $this->getScopeParameters() + $this->getCountryParameters());
    }

    public function canPersistGroupState(string $id): bool
    {
        return isset($this->structure->getSectionList()[$id]);
    }

    public function getPayflowActivationUrl(array $activation): string
    {
        return $this->getUrl(self::EDIT, [
            'section' => 'payment',
            'group' => $activation['group'],
            'field' => $activation['field'],
        ] + $this->getScopeParameters() + $this->getCountryParameters());
    }

    public function getSectionLabel(): string
    {
        return (string) $this->structure->getElement($this->getSectionId())->getLabel();
    }

    public function getFrameUrl(): string
    {
        $this->diagnostics->useFallback('embedded');
        $params = $this->getScopeParameters() + $this->getCountryParameters() + [
            'section' => $this->getSectionId(),
            '_query' => [LegacyFrame::PARAM => '1'],
        ];
        foreach (['group', 'field'] as $key) {
            $value = $this->getRequest()->getParam($key);
            if (is_string($value) && preg_match('/\A[a-zA-Z0-9_]+\z/', $value)) {
                $params[$key] = $value;
            }
        }
        if (isset($params['group'], $params['field'])) {
            $preparedSection = $this->structure->getElement($params['section'])->getId();
            $params['_fragment'] = implode('_', [$preparedSection, $params['group'], $params['field']]);
        }

        return $this->getUrl(self::EDIT, $params);
    }

    private function getCountryParameters(): array
    {
        return $this->getSectionId() === 'payment' ? PaymentSection::getCountryParameters($this->getRequest()) : [];
    }

    public function getHelpHtml(string $description): string
    {
        // Comments shipped by modules can be malformed (Magento_Analytics closes a `</br>`). Escaper turns every libxml
        // warning into an exception, logs it and drops the comment; collecting the warnings instead lets libxml repair
        // the markup, and Escaper still strips every tag and attribute it does not allow from the repaired document.
        $errors = libxml_use_internal_errors(true);
        try {
            $html = $this->_escaper->escapeHtml($description, self::HELP_TAGS);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($errors);
        }
        return preg_replace('/(<[a-z][a-z0-9]*\b[^<>]*?)\s+style="[^"]*"/i', '$1', $html) ?? $html;
    }

    public function isGroupOpen(array $group): bool
    {
        $extra = $this->authSession->getUser()?->getExtra();
        $selected = $this->getRequest()->getParam('group');
        $selected = is_string($selected) ? $this->getSectionId() . '_' . str_replace('/', '_', $selected) : '';

        return $selected === $group['id'] || (bool) ($extra['configState'][$group['id']] ?? true);
    }

    /**
     * Whether a section's top-level group is a frame that can be closed: in a big section (Payment Methods), the frames
     * past the first ten. The others are open Section frames that never close.
     */
    public function isFrameClosable(int $index, int $count): bool
    {
        return $count > self::OPEN_FRAMES && $index >= self::OPEN_FRAMES;
    }

    /**
     * Whether a frame that can be closed starts open: when a link asks for it (the group parameter), or when this admin
     * left it open (Magento's per-user group state); otherwise closed.
     */
    public function isFrameOpen(array $group): bool
    {
        $extra = $this->authSession->getUser()?->getExtra();
        $selected = $this->getRequest()->getParam('group');
        $selected = is_string($selected) ? $this->getSectionId() . '_' . str_replace('/', '_', $selected) : '';
        $stored = $extra['configState'][$group['id']] ?? null;

        return $selected === $group['id'] || str_starts_with($selected, $group['id'] . '_') || (bool) $stored;
    }

    /** The scope the page edits: default, website or store (a store view). */
    public function getScopeLevel(): string
    {
        $scope = $this->getScopeParameters();

        return isset($scope['store']) ? 'store' : (isset($scope['website']) ? 'website' : 'default');
    }

    /**
     * A group's items as the page lays them out: the settings set at a wider scope (LockedRows) in their place, and
     * every field or row that depends on an earlier one of the group under it ('children'), so it reads as part of it.
     * Subgroups stay where they are.
     *
     * @param array $items The group's items (SectionForm).
     * @param array $locked The group's rows set at a wider scope, each with the id of the item it goes before.
     * @return list<array{kind: string, item: array, children: list<array>}>
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Pure layout of form data, tested on its own.
    public static function arrangeItems(array $items, array $locked): array
    {
        $ids = array_column($items, 'id');
        $flat = [];
        foreach ($items as $item) {
            foreach ($locked as $row) {
                if (($row['before'] ?? null) === $item['id']) {
                    $flat[] = $row;
                }
            }
            $flat[] = $item;
        }
        foreach ($locked as $row) {
            if (!in_array($row['before'] ?? null, $ids, true)) {
                $flat[] = $row;
            }
        }

        // Nodes by position; a dependent's parent is the earliest earlier setting one of its rules names.
        $nodes = [];
        $byId = [];
        $roots = [];
        foreach ($flat as $index => $item) {
            $kind = (string) ($item['kind'] ?? 'field');
            $nodes[$index] = ['kind' => $kind, 'item' => $item, 'children' => []];
            $parent = null;
            if ($kind !== 'group') {
                foreach ((array) ($item['depends'] ?? []) as $rule) {
                    if (isset($byId[$rule['id'] ?? ''])) {
                        $parent = $byId[$rule['id']];
                        break;
                    }
                }
                $byId[(string) $item['id']] = $index;
            }
            if ($parent === null) {
                $roots[] = $index;
            } else {
                $nodes[$parent]['children'][] = $index;
            }
        }
        $build = static function (int $index) use (&$build, $nodes): array {
            $node = $nodes[$index];
            $node['children'] = array_map($build, $node['children']);
            return $node;
        };

        return array_map($build, $roots);
    }

    private function getSectionId(): string
    {
        $section = $this->getRequest()->getParam('section');
        return is_string($section) ? $section : '';
    }

    private function getScopeParameters(): array
    {
        $scope = [];
        foreach (['website', 'store'] as $name) {
            $value = $this->getRequest()->getParam($name);
            if ($value && is_scalar($value)) {
                $scope[$name] = (string) $value;
            }
        }
        return $scope;
    }
}
