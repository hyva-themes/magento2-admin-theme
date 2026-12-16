<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Hyva\AdminFoundation\Model\Value;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Phrase;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderFactory;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Bookmark;
use Magento\Ui\Component\Container;
use Magento\Ui\Component\DataSource;
use Magento\Ui\Component\ExportButton;
use Magento\Ui\Component\Filters;
use Magento\Ui\Component\Filters\Type\Search;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\MassAction;
use Magento\Ui\Component\MassAction\Columns\Column as Selection;
use Magento\Ui\Component\Paging;

class DiscoveredListingControls
{
    /**
     * @param PreparedAdminAction $actions
     * @param AuthorizationInterface $authorization
     * @param ListingEditor $editor
     * @param ButtonProviderFactory $buttonProviders
     * @param FallbackDiagnostics $diagnostics
     * @param array $listings
     * @param array $filterComponents
     * @param array $selectionComponents
     */
    public function __construct(
        private readonly PreparedAdminAction $actions,
        private readonly AuthorizationInterface $authorization,
        private readonly ListingEditor $editor,
        private readonly ButtonProviderFactory $buttonProviders,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly array $listings = [],
        private readonly array $filterComponents = [],
        private readonly array $selectionComponents = []
    ) {
    }

    /**
     * Check whether the listing's filters hide the filters of the fields the page address scopes.
     *
     * Whether the listing's filters component is a declared one that hides the filter of each field the page address
     * scopes (`hide_scoped_filters` in `filterComponents`), so the native grid offers no filter for those fields.
     *
     * @param UiComponentInterface $listing
     * @return bool
     */
    public function hidesScopedFilters(UiComponentInterface $listing): bool
    {
        foreach ($listing->getChildComponents() as $child) {
            foreach ($child instanceof Container ? $child->getChildComponents() : [] as $control) {
                if ($control instanceof Filters) {
                    $component = $control->getData('config/component');
                    return is_string($component)
                        && ($this->filterComponents[$component] ?? null) === 'hide_scoped_filters';
                }
            }
        }

        return false;
    }

    /**
     * Check that the listing has only one stock toolbar with controls the native grid reproduces.
     *
     * @param UiComponentInterface $listing
     * @param string $massActionType
     * @return bool
     */
    public function supports(UiComponentInterface $listing, string $massActionType = MassAction::class): bool
    {
        if ($listing->getData('actions') || $listing->getData('html_blocks')) {
            $this->diagnostics->record('grid.controls.legacy_actions', ['component' => $listing->getName()]);
            return false;
        }
        $toolbar = false;
        foreach ($listing->getChildComponents() as $child) {
            if ($child instanceof DataSource || $child instanceof Columns) {
                continue;
            }
            $component = $child->getData('config/component');
            if ($child instanceof Container && $component === 'Magento_MediaGalleryUi/js/grid/messages'
                && !$child->getChildComponents()
                && !array_diff(array_keys($child->getData('config')), ['component', 'sortOrder', 'messageDelay'])
            ) {
                // This empty sink is used by the stock media grid. Native controls report failures in the grid.
                continue;
            }
            if ($toolbar || !$child instanceof Container || ($component !== 'Magento_Ui/js/grid/toolbar'
                && ($component !== 'uiComponent' || $child->getData('config/template') !== 'ui/grid/toolbar'))
            ) {
                $this->rejectControl('grid.controls.toolbar', $listing->getName(), $child);
                return false;
            }
            $toolbar = true;
            foreach ($child->getChildComponents() as $control) {
                $component = $control->getData('config/component');
                $supported = match (true) {
                    $control instanceof Bookmark => $component === 'Magento_Ui/js/grid/controls/bookmarks/bookmarks',
                    $control instanceof Search => $component === 'Magento_Ui/js/grid/search/search',
                    $control instanceof Paging => $component === 'Magento_Ui/js/grid/paging/paging',
                    $control instanceof Filters => $component === 'Magento_Ui/js/grid/filters/filters'
                        || isset($this->filterComponents[$component]),
                    $control instanceof $massActionType => in_array($component, [
                        'Magento_Ui/js/grid/massactions', 'Magento_Ui/js/grid/tree-massactions',
                    ], true),
                    $control instanceof ExportButton => $component === 'Magento_Ui/js/grid/export',
                    default => $component === 'Magento_Ui/js/grid/controls/columns',
                };
                if (!$supported) {
                    $this->rejectControl('grid.controls.toolbar_item', $listing->getName(), $control);
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Translate the listing's page buttons into toolbar links the user may open, or null when one is unsupported.
     *
     * @param UiComponentInterface $listing
     * @return array|null
     */
    public function buttons(UiComponentInterface $listing): ?array
    {
        $buttons = [];
        foreach ($listing->getData('buttons') ?? [] as $name => $button) {
            $override = $this->listings[$listing->getContext()->getNamespace()]['buttons'][$name] ?? [];
            if (($override['replaced'] ?? false) === true) {
                continue; // The listing's native layout handle supplies this control.
            }
            if ($override && is_array($button)) {
                $button = $override + $button;
            }
            $context = ['component' => $listing->getName(), 'control' => (string) $name];
            $acl = is_array($button) ? ($button['aclResource'] ?? null) : null;
            if (is_string($acl) && $acl !== '' && !$this->authorization->isAllowed($acl)) {
                continue;
            }
            if (!is_array($button) || !Value::isText($button['label'] ?? null)
                || ($acl !== null && (!is_string($acl) || $acl === ''))
                || array_diff(array_keys($button), [
                    'url', 'on_click', 'name', 'id', 'title', 'label', 'class', 'type', 'sort_order', 'aclResource',
                ])
                || ($button['type'] ?? 'button') !== 'button' || !is_string($button['class'] ?? '')
                || (isset($button['title']) && !Value::isText($button['title']))
                || (isset($button['id']) && !is_string($button['id']))
                || !preg_match('/\A[\w\s-]*\z/', $button['class'] ?? '')
            ) {
                $this->diagnostics->record('grid.controls.button_configuration', $context);
                return null;
            }
            $url = $this->buttonUrl($listing, $button);
            // Magento shows the button to every user: a controller that authorises at dispatch keeps it.
            $link = $url !== null ? $this->actions->toolbarLink($url, $acl, true) : null;
            if ($link === null && !isset($button['url'])) {
                $link = $this->actions->confirmedPost($button['on_click'] ?? null, $acl, true);
            }
            if ($link === null) {
                $this->diagnostics->record('grid.controls.button_action', $context);
                return null;
            }
            if ($link['resource'] === null || $this->authorization->isAllowed($link['resource'])) {
                $buttons[] = [
                    'url' => $link['url'],
                    'label' => $button['label'],
                    'primary' => (bool) array_intersect(
                        ['primary', 'action-primary'],
                        preg_split('/\s+/', $button['class'] ?? '')
                    ),
                    'id' => $button['id'] ?? (string) $name,
                    'class' => $button['class'] ?? '',
                    'title' => $button['title'] ?? null,
                    'sort' => (int) ($button['sort_order'] ?? 0),
                ] + array_intersect_key($link, ['postMessage' => true]);
            }
        }
        usort($buttons, static fn (array $left, array $right): int => $left['sort'] <=> $right['sort']);

        return $buttons;
    }

    /**
     * Replace button provider classes in the listing's buttons with the button data they give, dropping empty ones.
     *
     * @param UiComponentInterface $listing
     * @return void
     */
    public function resolveButtonProviders(UiComponentInterface $listing): void
    {
        $buttons = $listing->getData('buttons');
        if (!$buttons) {
            return;
        }
        foreach ($buttons as $key => $button) {
            if (!is_string($button)) {
                continue;
            }
            $data = $this->buttonProviders->create($button)->getButtonData();
            if ($data) {
                $buttons[$key] = $data;
            } else {
                unset($buttons[$key]);
            }
        }
        $listing->setData('buttons', $buttons);
    }

    /**
     * Describe the inline editor's save URL and index field, empty without one, or null when it cannot be reproduced.
     *
     * @param Columns $columns
     * @return array|null
     */
    public function editorContract(Columns $columns): ?array
    {
        $config = $columns->getData('config/editorConfig');
        if (empty($config['enabled'])) {
            return [];
        }
        $url = $config['clientConfig']['saveUrl'] ?? null;
        $field = $config['indexField'] ?? null;
        $resource = is_string($url) ? $this->actions->getResource($url, 'POST') : null;

        if (!$resource || !is_string($field) || !preg_match('/\A[a-zA-Z0-9_]+\z/', $field)) {
            $this->rejectControl('grid.controls.inline_editor', $columns->getContext()->getNamespace(), $columns);
            return null;
        }

        return [
            'saveUrl' => $url, 'resource' => $resource, 'indexField' => $field,
            'batchErrorPrefix' => $this->listings[$columns->getContext()->getNamespace()]['batchErrorPrefix'] ?? '',
        ];
    }

    /**
     * Translate the mass actions the user may run on selected rows, empty when none, or null when unsupported.
     *
     * @param UiComponentInterface|null $component
     * @param Columns $columns
     * @param string $namespace
     * @param array $editorContract
     * @param bool $canEdit
     * @param array $sourceActions
     * @param array $scope
     * @return array|null
     */
    public function bulkActions(
        ?UiComponentInterface $component,
        Columns $columns,
        string $namespace,
        array $editorContract,
        bool $canEdit,
        array $sourceActions,
        array $scope
    ): ?array {
        // The listing has already matched the component against its mass-action class, which need not extend Magento's
        // (the product grid's is Magento\Catalog\Ui\Component\Product\MassAction).
        if ($component === null || $component->getData('config/componentDisabled')
            || $component->getData('config/visible') === false
        ) {
            return [];
        }
        if (!in_array($component->getData('config/component'), [
            'Magento_Ui/js/grid/massactions', 'Magento_Ui/js/grid/tree-massactions',
        ], true)) {
            $this->rejectControl('grid.controls.mass_action', $namespace, $component);
            return null;
        }
        $selections = array_filter($columns->getChildComponents(), static fn ($column) => $column instanceof Selection);
        $selection = count($selections) === 1 ? reset($selections) : null;
        $id = $selection ? $selection->getData('config/indexField') : null;
        $selector = $selection?->getData('config/component');
        $selects = $selector === 'Magento_Ui/js/grid/columns/multiselect'
            || (is_string($selector) && ($this->selectionComponents[$selector] ?? false) === true);
        if (!is_string($id) || !preg_match('/\A[a-zA-Z0-9_]+\z/', $id) || !$selects
            || $selection->getData('config/componentDisabled')
        ) {
            $this->rejectControl('grid.controls.mass_action_selection', $namespace, $selection ?? $component);
            return null;
        }
        $edit = $id === ($editorContract['indexField'] ?? null)
            ? $this->editor->batchLabel($component, $columns, $namespace, $id) : null;
        $fields = $scope + ListingInput::postFields($component, $namespace);
        $actions = $this->translateActions($sourceActions, $component, $namespace, $fields, $edit);
        if ($actions === null) {
            return null;
        }
        if (!$actions && !($edit !== null && $canEdit)) {
            return [];
        }
        $bulk = UiBulkActions::selection($id, $actions, $actions ? $fields : null);
        if ($edit !== null && $canEdit) {
            $bulk['inlineEdit'] = $edit;
        }

        return $bulk;
    }

    private function translateActions(
        array $sourceActions,
        UiComponentInterface $component,
        string $namespace,
        array $fields,
        string|Phrase|null $edit,
        bool $nested = false
    ): ?array {
        $tree = !$nested && $component->getData('config/component') === 'Magento_Ui/js/grid/tree-massactions';
        $actions = [];
        foreach ($sourceActions as $action) {
            if (!is_array($action)) {
                return null;
            }
            if ($nested) {
                $action += ['component' => 'uiComponent'];
            }
            if (!empty($action['actionDisable']) || !($action['visible'] ?? true)) {
                continue;
            }
            if (($action['type'] ?? null) === 'edit' && $edit !== null && $edit === ($action['label'] ?? null)) {
                continue;
            }
            $type = $action['type'] ?? null;
            $action = TemplateFlag::strip($action);
            if ($action !== null && is_array($action['confirm'] ?? null) && $action['confirm']) {
                $confirm = TemplateFlag::strip($action['confirm']);
                $action = $confirm ? ['confirm' => $confirm] + $action : null;
            }
            if ($action === null) {
                $this->rejectControl('grid.controls.mass_action', $namespace, $component, [
                    'action' => is_string($type) ? $type : '',
                ]);
                return null;
            }
            $url = $action['url'] ?? null;
            $confirm = $action['confirm'] ?? null;
            $acl = $action['aclResource'] ?? null;
            $children = $tree ? ($action['actions'] ?? null) : null;
            if ($children !== null && !array_key_exists('url', $action) && !array_key_exists('confirm', $action)) {
                unset($action['actions']);
            }
            // Magento shows the action to every user. A controller that authorises in _isAllowed() has no resource
            // to hide it by, and decides on dispatch, as under Magento's grid; a URL that is not an admin controller
            // accepting the post keeps the original grid.
            $target = is_string($url) ? $this->actions->adminTarget($url, 'POST') : null;
            $resource = $target['resource'] ?? null;
            if (($resource !== null && !$this->authorization->isAllowed($resource))
                || (is_string($acl) && $acl !== '' && !$this->authorization->isAllowed($acl))
            ) {
                continue;
            }
            if (($children === null && $target === null) || !is_string($type) || isset($actions[$type])
                || !preg_match('/\A[a-zA-Z0-9_-]+\z/', $type)
                || ($action['component'] ?? null) !== 'uiComponent' || !Value::isText($action['label'] ?? null)
                || ($action['isAjax'] ?? false) !== false
                || (array_key_exists('aclResource', $action) && (!is_string($acl) || $acl === ''))
                || (array_key_exists('confirm', $action) && (!is_array($confirm)
                    || !Value::isText($confirm['message'] ?? null)
                    || array_diff(array_keys($confirm), ['title', 'message'])))
                // sortOrder only places the action in Magento's list (Adobe Commerce's Move to Archive sets it).
                || array_diff(array_keys($action), [
                    'type', 'url', 'label', 'confirm', 'actionDisable', 'component', 'isAjax', 'visible', 'aclResource',
                    'sortOrder',
                ])
            ) {
                $this->rejectControl('grid.controls.mass_action', $namespace, $component, [
                    'action' => is_string($type) ? $type : '',
                ]);
                return null;
            }
            if ($children !== null) {
                $children = $children instanceof \JsonSerializable ? $children->jsonSerialize() : $children;
                if (!is_array($children)) {
                    return null;
                }
                $items = $this->translateActions($children, $component, $namespace, $fields, null, true);
                if ($items === null) {
                    return null;
                }
                if ($items) {
                    $actions[$type] = ['label' => $action['label'], 'children' => $items];
                }
                continue;
            }
            $actions[$type] = [
                'url' => $url,
                'label' => $action['label'],
                'message' => $confirm['message'] ?? null,
                'option' => [],
                'fields' => $fields,
                'direct' => $confirm === null,
            ];
        }

        return $actions;
    }

    /**
     * Resolve the URL a button opens, from its route or its navigating click handler.
     *
     * @param UiComponentInterface $listing
     * @param array $button
     * @return string|null
     */
    private function buttonUrl(UiComponentInterface $listing, array $button): ?string
    {
        if (isset($button['url'])) {
            return is_string($button['url']) && !isset($button['on_click'])
                ? $listing->getContext()->getUrl($button['url']) : null;
        }
        return $this->actions->getNavigationUrl($button['on_click'] ?? null);
    }

    /**
     * Record why a listing control keeps the grid on Magento's page, for the developer fallback report.
     *
     * @param string $code
     * @param string $listing
     * @param UiComponentInterface $control
     * @param array $context
     * @return void
     */
    private function rejectControl(
        string $code,
        string $listing,
        UiComponentInterface $control,
        array $context = []
    ): void {
        $this->diagnostics->record($code, $context + [
            'component' => $listing,
            'control' => $control->getName(),
            'class' => $control::class,
            'javascript' => $control->getData('config/component'),
        ]);
    }
}
