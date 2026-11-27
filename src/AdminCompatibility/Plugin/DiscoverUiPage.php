<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Form\DiscoveredForm;
use Hyva\AdminCompatibility\Model\Form\UiForm;
use Hyva\AdminCompatibility\Model\Grid\DiscoveredListing;
use Hyva\AdminCompatibility\Model\Grid\DiscoveredListingControls;
use Hyva\AdminCompatibility\Model\Grid\ListingCompanions;
use Hyva\AdminCompatibility\Model\Grid\PreparedAdminAction;
use Hyva\AdminCompatibility\Model\Grid\UiBookmarks;
use Hyva\AdminCompatibility\Model\Grid\UiExports;
use Hyva\AdminCompatibility\Model\Grid\UiListingFactory;
use Hyva\AdminFoundation\Model\Layout\HyvaHandles;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Text;
use Magento\Framework\View\Element\UiComponent\Config\ManagerInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Magento\Ui\Component\Form;
use Magento\Ui\Config\DataFactory;
use Psr\Log\LoggerInterface;

class DiscoverUiPage
{
    private const GRID_QUERY = ['search', 'filters', 'sorting', 'paging', UiBookmarks::VIEW, UiBookmarks::COLUMNS];

    private bool $checking = false;

    public function __construct(
        private readonly Http $request,
        private readonly SelectTheme $themeSelector,
        private readonly DesignInterface $design,
        private readonly AuthorizationInterface $authorization,
        private readonly ProcessorFactory $updates,
        private readonly UiListingFactory $listings,
        private readonly DiscoveredListing $listing,
        private readonly DiscoveredListingControls $controls,
        private readonly ListingCompanions $companions,
        private readonly PreparedAdminAction $actions,
        private readonly UiExports $exports,
        private readonly DataFactory $uiConfig,
        private readonly UiForm $forms,
        private readonly DiscoveredForm $form,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly LoggerInterface $logger,
        private readonly HyvaHandles $hyvaHandles
    ) {
    }

    public function beforeCreate(
        PageFactory|ResultFactory $factory,
        mixed $type = false,
        array $arguments = []
    ): ?array {
        if ($this->checking || !$this->isPage($factory, $type) || !$this->request->isGet() || $this->request->isAjax()
            || $this->themeSelector->isKnownRoute() || $this->themeSelector->isDiscoveredRoute()
        ) {
            return null;
        }

        $action = strtolower($this->request->getFullActionName());
        $theme = $this->themeSelector->getCandidateTheme();
        if (!$theme) {
            return null;
        }
        if ($this->request->getBeforeForwardInfo()) {
            $this->diagnostics->record('grid.discovery.forwarded_request', ['handle' => $action]);
            return null;
        }
        $resource = $this->listing->getResource($action);
        if (!$resource) {
            $this->diagnostics->record('grid.discovery.controller_acl_missing', ['handle' => $action]);
            return null;
        }
        if (!$this->authorization->isAllowed($resource)) {
            return null;
        }

        $this->checking = true;
        try {
            $elements = $this->getPageElements($action, $theme);
            if ($elements === null) {
                return null;
            }
            [$component, $siblings, $pageLayout] = $elements;
            $definition = $this->uiConfig->create(['componentName' => $component])->get($component);
            $class = $definition[ManagerInterface::COMPONENT_ATTRIBUTES_KEY]['class'] ?? null;
            if (is_string($class) && is_a($class, Form::class, true)) {
                if ($pageLayout && $pageLayout !== 'admin-1column') {
                    $this->diagnostics->record('form.discovery.page_layout', ['component' => $component, 'layout' => $pageLayout]);
                    return null;
                }
                if ($this->prepareForm($action, $component, $resource, $siblings, $theme)) {
                    return [$type, ['isIsolated' => true] + $arguments];
                }
                return null;
            }
            if (array_diff(array_keys($this->request->getUserParams()), ['key'])
                || array_diff(array_keys($this->request->getQuery()->toArray()), self::GRID_QUERY)
            ) {
                $this->diagnostics->record('grid.discovery.request_parameters', ['handle' => $action]);
                return null;
            }
            $source = $this->listings->create([
                'namespace' => $component,
                'resource' => $resource,
                'discover' => true,
                'discoveredControls' => $this->controls,
                'preparedAction' => $this->actions,
                'exports' => $this->exports,
            ]);
            if ($source->prepare($this->request)
                && ($companions = $this->companions->prepare($theme, $component, $siblings)) !== null
            ) {
                $this->themeSelector->selectDiscoveredTheme($this->design, $theme);
                $this->listing->prepare($component, $source, $companions);

                return [$type, ['isIsolated' => true] + $arguments];
            }
        } catch (\Throwable $error) {
            $this->diagnostics->record('ui.discovery.error', ['handle' => $action]);
            $this->logger->debug('Cannot discover an admin UI component for ' . $action, ['exception' => $error]);
        } finally {
            $this->checking = false;
        }

        return null;
    }

    public function afterCreate(PageFactory|ResultFactory $factory, ResultInterface $result, mixed $type = false): ResultInterface
    {
        if ($result instanceof Page && $this->isPage($factory, $type)) {
            $action = strtolower($this->request->getFullActionName());
            $this->form->bind($result, $action);
            $this->listing->bind($result, $action);
        }

        return $result;
    }

    private function isPage(PageFactory|ResultFactory $factory, mixed $type): bool
    {
        return $factory instanceof PageFactory ? !$type : $type === ResultFactory::TYPE_PAGE;
    }

    private function prepareForm(
        string $action,
        string $component,
        string $resource,
        array $siblings,
        ThemeInterface $theme
    ): bool {
        if ($this->request->getHeader('X-Hyva-Admin-Grid')) {
            return false;
        }
        if (count($siblings) !== 1) {
            if ($this->diagnostics->canReport()) {
                foreach (array_diff_key($siblings, [$component => true]) as $xml) {
                    $this->rejectLayout('form.discovery.layout_companions', $action, new \SimpleXMLElement($xml), [
                        'component' => $component,
                    ]);
                }
            }
            return false;
        }
        $prepared = $this->forms->prepare($component, $resource, $this->request, theme: $theme);
        if ($prepared === null) {
            return false;
        }

        $this->themeSelector->selectDiscoveredTheme($this->design, $theme);
        $this->form->prepare($action, $component, $prepared);
        return true;
    }

    private function getPageElements(string $action, ThemeInterface $theme): ?array
    {
        $updates = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_grid_discovery']);
        $updates->load([$action, ...$this->hyvaHandles->for([$action], $action)]);
        $component = null;
        $siblings = [];
        foreach ($updates->asSimplexml()->children() as $region) {
            if ($region->getName() === 'update' && $region->count() === 0 && count($region->attributes()) === 1
                && preg_match('/\A[\w-]+\z/', (string) $region['handle'])
            ) {
                continue; // The merge already resolved the referenced handle.
            }
            if ($region->getName() === 'head') {
                foreach ($region->children() as $asset) {
                    if (!in_array($asset->getName(), ['css', 'title', 'meta', 'link', 'attribute', 'remove'], true)) {
                        return $this->rejectLayout('grid.layout.head_directive', $action, $asset);
                    }
                }
                continue;
            }
            if ($region->getName() !== 'body') {
                return $this->rejectLayout('grid.layout.page_directive', $action, $region);
            }
            foreach ($region->children() as $container) {
                $name = (string) $container['name'];
                $tag = $container->getName();
                if ($tag === 'referenceContainer' && $name !== '' && count($container->attributes()) === 1
                    && ($container->count() === 0 || in_array($name, DiscoveredForm::OPTIONAL_SLOTS, true))
                ) {
                    continue;
                }
                if (in_array($tag, ['referenceBlock', 'referenceContainer'], true)
                    && ($name === 'hyva.admin.grid' || str_starts_with($name, 'hyva.admin.grid.'))
                    && !isset($container['remove']) && !isset($container['display'])
                ) {
                    continue;
                }
                if ($tag !== 'referenceContainer' || $name !== 'content' || count($container->attributes()) !== 1) {
                    return $this->rejectLayout('grid.layout.body_directive', $action, $container);
                }
                foreach ($container->children() as $child) {
                    $name = (string) $child['name'];
                    $attributes = iterator_to_array($child->attributes());
                    if (!preg_match('/\A[a-zA-Z0-9_.-]+\z/', $name) || isset($siblings[$name])) {
                        return $this->rejectLayout('grid.layout.element_name', $action, $child);
                    }
                    if ($child->getName() === 'uiComponent' && $component === null
                        && !array_diff(array_keys($attributes), ['name', 'as', 'before', 'after']) && $child->count() === 0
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
                    } elseif ($child->getName() === 'block'
                        && ($child->count() === 0 || ($child->count() === 1 && isset($child->arguments)))
                        && !array_diff(array_keys($attributes), [
                            'name', 'class', 'template', 'as', 'before', 'after',
                        ])
                    ) {
                        $siblings[$name] = $child->asXML();
                    } else {
                        return $this->rejectLayout('grid.layout.content_directive', $action, $child);
                    }
                }
            }
        }

        if ($component === null) {
            $this->diagnostics->record('grid.layout.listing_missing', ['handle' => $action]);
            return null;
        }

        return [$component, $siblings, $updates->getPageLayout()];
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
