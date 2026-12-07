<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Hyva\AdminCompatibility\Model\Ui\LayoutPresentation;
use Hyva\AdminFoundation\Model\Layout\HyvaHandles;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Backend\Block\Widget\Grid;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Element\Text;
use Magento\Framework\View\Layout\ProcessorFactory;
use ReflectionClass;
use SimpleXMLElement;

class DiscoveredLegacyGrid
{
    public function __construct(
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly HyvaHandles $handles,
        private readonly LegacyGrid $translator,
        private readonly ListingCompanions $companions,
        private readonly AuthorizationInterface $authorization,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly LayoutPresentation $layoutPresentation,
        private readonly array $resources = []
    ) {
    }

    public function prepare(
        string $action,
        ThemeInterface $theme,
        Http $request,
        ?string $resource,
        SimpleXMLElement $xml
    ): ?array {
        $resources = (array) ($this->resources[$action] ?? []);
        if ($resource !== null && !in_array($resource, $resources, true)) {
            $resources[] = $resource;
        }
        if (!$resources || $request->isAjax() || $request->getParam('ajax')
            || !in_array($request->getParam('search'), [null, ''], true)
            || array_diff(array_keys($request->getUserParams()), ['key'])
            || array_diff(array_keys($request->getQuery()->toArray()), [
                'search', 'filters', 'sorting', 'paging', 'grid_reset', UiBookmarks::VIEW, UiBookmarks::COLUMNS,
            ])
        ) {
            return null;
        }

        if (!$this->hasGrid($xml)) {
            return null;
        }
        foreach ($resources as $required) {
            if (!$this->authorization->isAllowed($required)) {
                return null;
            }
        }

        $full = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_prepare_legacy']);
        $full->load(['admin-1column', 'default', $action, ...$this->handles->for([$action], $action)]);
        $layout = $this->layouts->create(['cacheable' => false]);
        $layout->prepare($full);
        $roots = $layout->getChildNames('content');
        if (count($roots) !== 1 || !$this->supportsRegions($xml, $layout, $roots[0])) {
            $this->diagnostics->record('grid.legacy.layout_companions', ['handle' => $action]);
            return null;
        }

        $root = $roots[0];
        $block = $layout->getBlock($root);
        $grid = $block instanceof Grid ? $block : $layout->getChildBlock($root, 'grid');
        if (!$grid instanceof Grid || !$this->usesGridRenderer($grid)
            || ($root !== $grid->getNameInLayout() && !$this->rendersOnlyGrid($layout, $root, $grid))
        ) {
            $this->diagnostics->record('grid.legacy.wrapper', ['handle' => $action, 'block' => $root]);
            return null;
        }

        if ($grid instanceof Grid\Extended && $grid->getUseAjax()) {
            // This page's controller renders the grid itself, so the page address carries the grid's state.
            $grid->setUseAjax(false);
        }
        $buttons = $this->companions->toolbarButtons($layout, null, $root);
        $prepared = $buttons !== null ? $this->translator->prepare($grid, $request) : null;
        if ($prepared === null) {
            $this->diagnostics->record('grid.legacy.unsupported', ['handle' => $action, 'block' => $grid->getNameInLayout()]);
            return null;
        }

        return [
            'component' => $grid->getNameInLayout(), 'grid' => $prepared,
            'replaced' => [$root, ...$layout->getChildNames('page.actions.toolbar')],
            'buttons' => $buttons, 'before' => [], 'after' => [],
        ];
    }

    private function hasGrid(SimpleXMLElement $xml): bool
    {
        foreach ($xml->xpath('.//block[@class]') as $node) {
            $class = (string) $node['class'];
            if (is_a($class, Grid::class, true) || is_a($class, Grid\Container::class, true)) {
                return true;
            }
        }
        return false;
    }

    private function usesGridRenderer(Grid $grid): bool
    {
        $type = new ReflectionClass($grid instanceof InterceptorInterface ? get_parent_class($grid) : $grid::class);
        if (in_array($type->getName(), [Grid::class, Grid\Extended::class], true)) {
            return true;
        }
        $stock = new ReflectionClass($grid instanceof Grid\Extended ? Grid\Extended::class : Grid::class);
        foreach (['toHtml', '_toHtml', '_afterToHtml', '_beforeToHtml'] as $method) {
            if ($type->getMethod($method)->getDeclaringClass()->getName()
                !== $stock->getMethod($method)->getDeclaringClass()->getName()
            ) {
                return false;
            }
        }
        return true;
    }

    private function supportsRegions(SimpleXMLElement $xml, LegacyLayout $layout, string $root): bool
    {
        foreach ($xml->children() as $region) {
            if ($region->getName() === 'update') {
                continue;
            }
            if ($region->getName() === 'head') {
                foreach ($region->children() as $asset) {
                    if (!in_array($asset->getName(), LayoutPresentation::HEAD_DIRECTIVES, true)) {
                        return false;
                    }
                }
                continue;
            }
            $children = match ($region->getName()) {
                'body' => $region->children(),
                'referenceContainer', 'referenceBlock', 'block' => [$region],
                default => null,
            };
            if ($children === null) {
                return false;
            }
            foreach ($children as $child) {
                $name = (string) $child['name'];
                if ($this->layoutPresentation->isSharedElement($child)
                    || ($child->getName() === 'referenceContainer' && $name !== ''
                        && count($child->attributes()) === 1 && $child->count() === 0)
                ) {
                    continue;
                }
                if (!in_array($child->getName(), ['referenceBlock', 'referenceContainer'], true)) {
                    return false;
                }
                while ($name && !in_array($name, ['content', $root, 'page.actions.toolbar'], true)) {
                    $name = $layout->getParentName($name);
                }
                if (!$name) {
                    return false;
                }
            }
        }
        return true;
    }

    private function rendersOnlyGrid(LegacyLayout $layout, string $root, Grid $grid): bool
    {
        $name = $grid->getNameInLayout();
        if (!in_array($name, $layout->getChildNames($root), true)) {
            return false;
        }
        // Render the original wrapper, including its toolbar hooks, without loading the grid twice. Other children
        // the wrapper holds but does not render (a stock container renders only its grid) leave the output unchanged.
        $marker = '<!--hyva-admin-discovered-grid-->';
        $layout->setBlock($name, $layout->createBlock(Text::class)->setText($marker));
        try {
            return trim($layout->renderElement($root, false)) === $marker;
        } finally {
            $layout->setBlock($name, $grid);
        }
    }
}
