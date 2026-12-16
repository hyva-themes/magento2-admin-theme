<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Form\LegacyGridTabs;
use Hyva\AdminCompatibility\Model\Form\DiscoveredForm;
use Hyva\AdminCompatibility\Model\Form\DiscoveredLegacyForm;
use Hyva\AdminCompatibility\Model\Form\UiForm;
use Hyva\AdminCompatibility\Model\Grid\DiscoveredLegacyGrid;
use Hyva\AdminCompatibility\Model\Grid\DiscoveredListing;
use Hyva\AdminCompatibility\Model\Grid\ListingCompanions;
use Hyva\AdminCompatibility\Model\Grid\UiBookmarks;
use Hyva\AdminCompatibility\Model\Grid\View\GridViews;
use Hyva\AdminCompatibility\Model\Grid\ListingSourceFactory;
use Hyva\AdminCompatibility\Model\Routing\ReplacementPageInterface;
use Hyva\AdminCompatibility\Model\Ui\LayoutPresentation;
use Hyva\AdminFoundation\Model\Layout\HyvaHandles;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\View;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Text;
use Magento\Framework\View\Element\UiComponent\Config\ManagerInterface;
use Magento\Framework\View\Element\UiComponent\DataProvider\DataProviderInterface;
use Magento\Framework\View\Layout;
use Magento\Framework\View\Layout\ConfigCondition;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Model\Layout\Merge;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Magento\Ui\Component\Form;
use Magento\Ui\Config\DataFactory;
use Psr\Log\LoggerInterface;

class DiscoverUiPage implements ResetAfterRequestInterface
{
    private const GRID_QUERY = [
        'search', 'filters', 'sorting', 'paging', UiBookmarks::VIEW, UiBookmarks::COLUMNS, GridViews::PARAM,
    ];

    private ?string $checkedAction = null;
    private ?string $replacementAction = null;
    private array $replacementHandles = [];

    /**
     * @param ReplacementPageInterface[] $replacementPages Pages discovered in place of a hand-written replacement layout.
     */
    public function __construct(
        private readonly Http $request,
        private readonly SelectTheme $themeSelector,
        private readonly DesignInterface $design,
        private readonly AuthorizationInterface $authorization,
        private readonly ProcessorFactory $updates,
        private readonly ConfigCondition $layoutConfig,
        private readonly ListingSourceFactory $listings,
        private readonly DiscoveredLegacyGrid $legacyGrids,
        private readonly DiscoveredListing $listing,
        private readonly ListingCompanions $companions,
        private readonly DataFactory $uiConfig,
        private readonly UiForm $forms,
        private readonly DiscoveredForm $form,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly LoggerInterface $logger,
        private readonly HyvaHandles $hyvaHandles,
        private readonly LayoutPresentation $layoutPresentation,
        private readonly DiscoveredLegacyForm $legacyForms,
        private readonly array $replacementPages = []
    ) {
    }

    public function _resetState(): void
    {
        $this->checkedAction = null;
        $this->replacementAction = null;
        $this->replacementHandles = [];
    }

    public function beforeCreate(PageFactory|ResultFactory $factory, mixed $type = false): void
    {
        if ($this->isPage($factory, $type)) {
            $this->prepare();
        }
    }

    public function beforeLoadLayout(
        View $view,
        $handles = null,
        $generateBlocks = true,
        $generateXml = true,
        $addActionHandles = true
    ): void {
        if (!$handles && $generateBlocks && $generateXml && $addActionHandles && $this->prepare()) {
            $this->rebindUpdate($view);
            $this->bind($view->getPage());
        }
    }

    private function prepare(): bool
    {
        if (!$this->request->isGet() || $this->request->isAjax()
            || $this->themeSelector->isKnownRoute() || $this->themeSelector->isDiscoveredRoute()
        ) {
            return false;
        }

        $action = strtolower($this->request->getFullActionName());
        if ($action === $this->checkedAction || !$this->listing->hasController($action)) {
            return false;
        }
        $theme = $this->themeSelector->getCandidateTheme();
        if (!$theme) {
            return false;
        }
        // Magento's "new" actions forward to "edit". Only a discovered form accepts that forward.
        $forwarded = (bool) $this->request->getBeforeForwardInfo();
        // A grid page's index action may forward unchanged to another action of the same controller (same ACL).
        $gridForward = $forwarded && !$this->isNewRecordForward() && $this->isSameControllerGridForward($action);
        if ($forwarded && !$gridForward && !$this->isNewRecordForward()) {
            $this->diagnostics->record('grid.discovery.forwarded_request', ['handle' => $action]);
            return false;
        }
        $resource = $this->listing->getResource($action);
        if ($resource && !$this->authorization->isAllowed($resource)) {
            return false;
        }

        // Both result factories and the legacy View can be used during one dispatch.
        $this->checkedAction = $action;
        try {
            $updates = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_grid_discovery']);
            $updates->load([$action, ...$this->hyvaHandles->for([$action], $action)]);
            $xml = $updates->asSimplexml();
            $pageLayout = $updates->getPageLayout();
            $replacement = $xml->xpath('./update[@handle="' . HyvaHandles::REPLACEMENT_CONTENT . '"]');
            if ($gridForward) {
                // Only a legacy grid page: its addresses (paging, sorting, filters) name the target action itself.
                if ($replacement || $xml->xpath('.//uiComponent') || $this->legacyForms->recognises($action, $xml)
                    || ($pageLayout && $pageLayout !== 'admin-1column')
                ) {
                    $this->diagnostics->record('grid.discovery.forwarded_request', ['handle' => $action]);
                    return false;
                }
                $forwarded = false;
            }
            if ($forwarded && !$replacement && !$xml->xpath('.//uiComponent') && $this->legacyForms->recognises($action, $xml)) {
                return $this->prepareLegacyForm($action, $theme, $xml, $pageLayout);
            }
            if ($forwarded && ($replacement || !$xml->xpath('.//uiComponent'))) {
                // A "new" page whose edit layout has no UI component is a legacy PHP form, not a forwarding problem.
                $this->diagnostics->record(
                    $replacement ? 'grid.discovery.forwarded_request' : 'form.discovery.legacy_form',
                    ['handle' => $action]
                );
                return false;
            }
            $handles = !$replacement && !$forwarded ? $this->discoverReplacement($action, $theme, $xml) : null;
            if ($handles !== null) {
                // The implementation recorded why a page of its kind keeps the original.
                if (!$handles) {
                    return false;
                }
                if (!$resource) {
                    $this->diagnostics->record('grid.discovery.controller_acl_missing', ['handle' => $action]);
                    return false;
                }
                $this->themeSelector->selectDiscoveredTheme($this->design, $theme);
                $this->replacementAction = $action;
                $this->replacementHandles = $handles;
                return true;
            }
            if ($replacement && $resource) {
                $listing = $xml->xpath('.//referenceBlock[@name="hyva.admin.grid"]/arguments/argument[@name="listing"]');
                if (!$listing) {
                    $this->replacementHandles = $this->discoverReplacement($action, $theme, $xml) ?? [];
                    $this->themeSelector->selectDiscoveredTheme($this->design, $theme);
                    $this->replacementAction = $action;
                    return true;
                }
                $component = (string) end($listing);
                if (!preg_match('/^[a-zA-Z0-9_]+$/D', $component)) {
                    return false;
                }
                $elements = [$component, [$component => ''], [], null, []];
            } elseif (!$xml->xpath('.//uiComponent')) {
                if ($this->legacyForms->recognises($action, $xml)) {
                    return $this->prepareLegacyForm($action, $theme, $xml, $pageLayout);
                }
                if ($pageLayout && $pageLayout !== 'admin-1column') {
                    return false;
                }
                $legacy = $this->themeSelector->duringRoutePreparation(
                    fn () => $this->legacyGrids->prepare($action, $theme, $this->request, $resource, $xml)
                );
                if ($legacy === null) {
                    return false;
                }
                $this->themeSelector->selectDiscoveredTheme($this->design, $theme);
                $this->listing->prepare($legacy['component'], $legacy['grid'], $legacy);
                return true;
            } else {
                $elements = $this->getPageElements($action, $xml);
            }
            if ($elements === null) {
                return false;
            }
            [$component, $siblings, $toolbar, $unsupportedFormSibling, $formHandles] = $elements;
            $definition = $this->uiConfig->create(['componentName' => $component])->get($component);
            if (!$resource) {
                // Older controllers authorize in _isAllowed() before creating their page.
                foreach ($definition[ManagerInterface::CHILDREN_KEY] ?? [] as $child) {
                    $provider = $child['arguments']['dataProvider'] ?? null;
                    if ($provider instanceof DataProviderInterface) {
                        $resource = $provider->getConfigData()['aclResource'] ?? null;
                        break;
                    }
                }
                if (!is_string($resource) || $resource === '' || !$this->authorization->isAllowed($resource)) {
                    $this->diagnostics->record('grid.discovery.controller_acl_missing', ['handle' => $action]);
                    return false;
                }
            }
            $class = $definition[ManagerInterface::COMPONENT_ATTRIBUTES_KEY]['class'] ?? null;
            if (is_string($class) && is_a($class, Form::class, true)) {
                if ($toolbar || ($pageLayout && $pageLayout !== 'admin-1column'
                    && !$this->onlyHoldsFormNavigation($pageLayout, $definition))
                ) {
                    $this->diagnostics->record('form.discovery.page_layout', ['component' => $component, 'layout' => $pageLayout]);
                    return false;
                }
                if ($unsupportedFormSibling !== null) {
                    $this->rejectLayout('form.discovery.layout_companions', $action, $unsupportedFormSibling, [
                        'component' => $component,
                    ]);
                    return false;
                }
                return $this->prepareForm($action, $component, $resource, count($siblings) > 1, $theme, $formHandles);
            }
            if ($formHandles || $forwarded) {
                return false;
            }
            $path = $this->request->getUserParams();
            unset($path['key']);
            $query = array_diff_key($this->request->getQuery()->toArray(), array_flip(self::GRID_QUERY));
            $scope = $path + $query;
            if (array_intersect_key($path, $query) || !$this->isGridScope($scope)) {
                $this->diagnostics->record('grid.discovery.request_parameters', ['handle' => $action]);
                return false;
            }
            $source = $this->listings->create($component, $resource);
            if ($source->prepare($this->request, $scope)
                && ($companions = $this->companions->prepare(
                    $theme,
                    $component,
                    $siblings,
                    $toolbar,
                    $action
                )) !== null
            ) {
                $this->themeSelector->selectDiscoveredTheme($this->design, $theme);
                if ($replacement) {
                    $this->replacementAction = $action;
                }
                $this->listing->prepare($component, $source->getGrid() + ['routeParams' => $path, 'scopeQuery' => $query], $companions);

                return true;
            }
        } catch (\Throwable $error) {
            $this->diagnostics->record('ui.discovery.error', ['handle' => $action]);
            $this->logger->debug('Cannot discover an admin UI component for ' . $action, ['exception' => $error]);
        }

        return false;
    }

    public function afterCreate(PageFactory|ResultFactory $factory, ResultInterface $result, mixed $type = false): ResultInterface
    {
        if ($result instanceof Page && $this->isPage($factory, $type)) {
            $this->bind($result);
        }

        return $result;
    }

    /**
     * A "new" action that adds its layout handles before forwarding to "edit" (the customer and RMA attribute editors)
     * creates the page's layout update for the theme of that dispatch. Nothing is loaded into it yet, so it starts
     * again for the discovered theme with the same handles. An update that already holds layout is left alone.
     */
    private function rebindUpdate(View $view): void
    {
        $layout = $view->getLayout();
        $update = $layout->getUpdate();
        $theme = $this->design->getDesignTheme();
        if (!$layout instanceof Layout || !$update instanceof Merge || $update->getTheme()->getId() === $theme->getId()
            || $update->asString() !== ''
        ) {
            return;
        }
        $fresh = $this->updates->create(['theme' => $theme]);
        $fresh->addHandle($update->getHandles());
        (new \ReflectionProperty(Layout::class, '_update'))->setValue($layout, $fresh);
    }

    private function bind(Page $page): void
    {
        $action = strtolower($this->request->getFullActionName());
        if ($action === $this->replacementAction) {
            $page->addHandle([HyvaHandles::REPLACEMENT_CONTENT, ...$this->replacementHandles]);
        }
        $this->form->bind($page, $action);
        $this->listing->bind($page, $action);
    }

    /**
     * Handles of the first registered replacement page that recognises the route, or null when none does.
     */
    private function discoverReplacement(string $action, ThemeInterface $theme, \SimpleXMLElement $xml): ?array
    {
        foreach ($this->replacementPages as $page) {
            $handles = $page instanceof ReplacementPageInterface ? $page->handles($action, $theme, $xml) : null;
            if ($handles !== null) {
                return array_values(array_filter(
                    $handles,
                    fn (mixed $handle): bool => is_string($handle) && preg_match('/\A[a-z0-9_]+\z/', $handle) === 1
                ));
            }
        }
        return null;
    }

    /**
     * A forward is the same grid request when it stays in the controller, adds no parameter and both actions
     * require the same ACL resource (Magento already authorised both). The target action must answer GET itself,
     * because the native grid's links address it directly.
     */
    private function isSameControllerGridForward(string $action): bool
    {
        $before = (array) $this->request->getBeforeForwardInfo();
        $from = strtolower(implode('_', [
            (string) ($before['route_name'] ?? ''), (string) ($before['controller_name'] ?? ''), (string) ($before['action_name'] ?? ''),
        ]));
        $resource = $this->listing->getResource($action);

        return ($before['route_name'] ?? null) === $this->request->getRouteName()
            && ($before['controller_name'] ?? null) === $this->request->getControllerName()
            && ($before['action_name'] ?? null) !== $this->request->getActionName()
            && ($before['params'] ?? null) === $this->request->getParams()
            && $resource !== null && $this->listing->getForwardingResource($from) === $resource;
    }

    private function isNewRecordForward(): bool
    {
        $before = $this->request->getBeforeForwardInfo();
        return ($before['action_name'] ?? null) === 'new' && $this->request->getActionName() === 'edit'
            && ($before['controller_name'] ?? null) === $this->request->getControllerName()
            && ($before['route_name'] ?? null) === $this->request->getRouteName()
            // The forward keeps the address's own parameters (a catalog event's category); it adds none.
            && (array) ($before['params'] ?? []) == $this->request->getParams();
    }

    private function isPage(PageFactory|ResultFactory $factory, mixed $type): bool
    {
        return $factory instanceof PageFactory ? !$type : $type === ResultFactory::TYPE_PAGE;
    }

    private function isGridScope(array $scope): bool
    {
        $reserved = [...self::GRID_QUERY, 'key', 'form_key', 'namespace', 'selected', 'excluded', 'items',
            'filters_modifier', 'isAjax', 'ajax', SelectTheme::LEGACY_PARAM];
        foreach ($scope as $name => $value) {
            if (!is_string($name) || !preg_match('/\A[a-zA-Z][a-zA-Z0-9_]*\z/', $name) || in_array($name, $reserved, true)
                || (!is_string($value) && !is_int($value)) || !$value || in_array($value, ['.', '..'], true)
                || strpbrk((string) $value, '/\\?#%+') !== false || preg_match('/[\x00-\x1f\x7f]/', (string) $value)
                || $this->request->getParam($name) !== $value
            ) {
                return false;
            }
        }
        return true;
    }

    private function prepareForm(
        string $action,
        string $component,
        string $resource,
        bool $hasSiblings,
        ThemeInterface $theme,
        array $layoutHandles
    ): bool {
        if ($this->request->getHeader('X-Hyva-Admin-Grid')) {
            return false;
        }
        $prepared = $this->forms->prepare($component, $resource, $this->request, theme: $theme);
        if ($prepared === null) {
            return false;
        }

        $this->themeSelector->selectDiscoveredTheme($this->design, $theme);
        $this->form->prepare($action, $component, $prepared, $hasSiblings, [...$layoutHandles, ...($prepared['handles'] ?? [])]);
        return true;
    }

    /**
     * A two-column page whose side column only receives the form's own tab navigation. The layout itself cannot add
     * to that column: getPageElements() only accepts the content area, the toolbar and the editor header.
     */
    private function onlyHoldsFormNavigation(string $pageLayout, array $definition): bool
    {
        $layout = $definition[ManagerInterface::COMPONENT_ARGUMENTS_KEY]['data']['layout'] ?? null;
        return $pageLayout === 'admin-2columns-left' && is_array($layout)
            && ($layout['navContainerName'] ?? null) === 'left' && ($layout['type'] ?? null) === 'tabs'
            && !array_diff(array_keys($layout), ['type', 'navContainerName']);
    }

    private function prepareLegacyForm(string $action, ThemeInterface $theme, \SimpleXMLElement $xml, ?string $pageLayout): bool
    {
        $prepared = $this->themeSelector->duringRoutePreparation(
            fn () => $this->legacyForms->prepare($action, $theme, $this->request, $xml, $pageLayout)
        );
        // A grid request is answered only by a form that shows a grid below it (an ajax grid tab).
        if ($prepared === null || ($this->request->getHeader('X-Hyva-Admin-Grid')
            && !in_array(LegacyGridTabs::HANDLE, (array) ($prepared['handles'] ?? []), true))
        ) {
            return false;
        }

        $this->themeSelector->selectDiscoveredTheme($this->design, $theme);
        $this->form->prepare($action, $action, $prepared, false, $prepared['handles']);
        return true;
    }

    private function getPageElements(string $action, \SimpleXMLElement $xml): ?array
    {
        $component = null;
        $names = [];
        $siblings = [];
        $toolbar = [];
        $unsupportedFormSibling = null;
        $forms = $xml->xpath('./update[@handle="editor"]') ? $xml->xpath('.//referenceContainer[@name="content"]/uiComponent') : [];
        $plainForm = count($forms) === 1 && $this->layoutPresentation->supportsFormWithoutWysiwyg((string) $forms[0]['name']);
        $formHandles = $plainForm ? [LayoutPresentation::PLAIN_FORM => true] : [];
        foreach ($xml->children() as $region) {
            if ($region->getName() === 'update' && $region->count() === 0 && count($region->attributes()) === 1
                && preg_match('/\A[\w-]+\z/', (string) $region['handle'])
            ) {
                continue; // The merge already resolved the referenced handle.
            }
            if ($region->getName() === 'head') {
                foreach ($region->children() as $asset) {
                    if (!in_array($asset->getName(), LayoutPresentation::HEAD_DIRECTIVES, true)
                        || ($plainForm && !$this->layoutPresentation->plainFormHeadAsset($asset))
                    ) {
                        return $this->rejectLayout('grid.layout.head_directive', $action, $asset);
                    }
                }
                continue;
            }
            $containers = match ($region->getName()) {
                'body' => $region->children(),
                'referenceContainer', 'referenceBlock', 'block' => [$region],
                default => null,
            };
            if ($containers === null) {
                return $this->rejectLayout('grid.layout.page_directive', $action, $region);
            }
            foreach ($containers as $container) {
                $name = (string) $container['name'];
                $tag = $container->getName();
                if ($this->layoutPresentation->isSharedElement($container)) {
                    continue;
                }
                if ($this->layoutPresentation->isPageTitle($container)) {
                    $unsupportedFormSibling ??= $container;
                    continue;
                }
                if ($plainForm && $this->layoutPresentation->isStandardEditorRegion($container)) {
                    continue;
                }
                if ($tag === 'referenceContainer' && $name !== '' && count($container->attributes()) === 1
                    && ($container->count() === 0 || in_array($name, DiscoveredForm::OPTIONAL_SLOTS, true))
                ) {
                    continue;
                }
                $isToolbar = $name === 'page.actions.toolbar' && in_array($tag, ['referenceBlock', 'referenceContainer'], true);
                $formHeader = $name === LayoutPresentation::HEADER_LEFT
                    && $tag === 'referenceContainer' && count($container->attributes()) === 1;
                $content = $tag === 'referenceContainer' && $name === 'content'
                    && !array_diff(array_keys(iterator_to_array($container->attributes())), ['name', 'htmlTag', 'htmlClass', 'htmlId']);
                if (!$content && !$formHeader && (!$isToolbar || count($container->attributes()) !== 1)) {
                    return $this->rejectLayout('grid.layout.body_directive', $action, $container);
                }
                foreach ($container->children() as $child) {
                    if (in_array($child->getName(), ['block', 'uiComponent'], true)
                        && ((!empty($child['ifconfig']) && !$this->layoutConfig->isVisible(['configPath' => (string) $child['ifconfig']]))
                            || (!empty($child['aclResource']) && !$this->authorization->isAllowed((string) $child['aclResource'])))
                    ) {
                        continue;
                    }
                    if ($content && $this->layoutPresentation->isReplacedGridBlock($child)) {
                        continue;
                    }
                    $name = (string) $child['name'];
                    if (!preg_match('/\A[a-zA-Z0-9_.-]+\z/', $name) || isset($names[$name])) {
                        return $this->rejectLayout('grid.layout.element_name', $action, $child);
                    }
                    $names[$name] = true;
                    if ($formHeader) {
                        if (!$this->layoutPresentation->supportsFormBlock(LayoutPresentation::HEADER_LEFT, $child)) {
                            return $this->rejectLayout('form.discovery.layout_companions', $action, $child);
                        }
                        $formHandles[LayoutPresentation::HEADER_HANDLE] = true;
                        continue;
                    }
                    $attributes = iterator_to_array($child->attributes());
                    if (!$isToolbar && $child->getName() === 'uiComponent' && $component === null
                        && !array_diff(array_keys($attributes), ['name', 'as', 'before', 'after', 'ifconfig', 'aclResource']) && $child->count() === 0
                        && preg_match('/\A[a-zA-Z0-9_]+\z/', $name)
                    ) {
                        $component = $name;
                        $document = new \DOMDocument();
                        $placeholder = $document->appendChild($document->createElement('block'));
                        $placeholder->setAttribute('class', Text::class);
                        foreach ($attributes as $attribute => $value) {
                            $placeholder->setAttribute($attribute, (string) $value);
                        }
                        $siblings[$name] = $document->saveXML($placeholder);
                        continue;
                    }
                    if ($child->getName() !== 'block'
                        || ($child->count() !== 0 && ($child->count() !== 1 || !isset($child->arguments)))
                        || array_diff(array_keys($attributes), [
                            'name', 'class', 'template', 'as', 'before', 'after', 'ifconfig', 'aclResource',
                        ])
                    ) {
                        return $this->rejectLayout('grid.layout.content_directive', $action, $child);
                    }
                    if ($isToolbar) {
                        $toolbar[$name] = $child->asXML();
                        continue;
                    }
                    $siblings[$name] = $child->asXML();
                    if ($unsupportedFormSibling === null && !$this->layoutPresentation->isPlainTextBlock($child)
                        && !$this->layoutPresentation->supportsFormBlock('content', $child)
                    ) {
                        $unsupportedFormSibling = $child;
                    }
                }
            }
        }

        if ($component === null) {
            $this->diagnostics->record('grid.layout.listing_missing', ['handle' => $action]);
            return null;
        }

        return [$component, $siblings, $toolbar, $unsupportedFormSibling, array_keys($formHandles)];
    }

    private function rejectLayout(
        string $code,
        string $handle,
        \SimpleXMLElement $node,
        array $context = []
    ): ?array {
        $this->diagnostics->record($code, [
            'handle' => $handle,
            'node' => $node->getName(),
            'block' => (string) $node['name'],
            'class' => (string) $node['class'],
            'template' => (string) $node['template'],
            'asset' => (string) $node['src'],
        ] + $context);
        return null;
    }
}
