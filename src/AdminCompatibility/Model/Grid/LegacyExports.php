<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Hyva\AdminFoundation\Model\StockClass;
use Magento\Backend\Block\Widget\Grid;
use Magento\Backend\Block\Widget\Grid\Export;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Phrase;

/**
 * Translates a legacy grid's export choices.
 *
 * A grid declared in `grids` keeps its declared routes and resources. The stock export block of any other grid is
 * read from its own export types when each type's signed admin route names a controller that declares its resource.
 */
class LegacyExports
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly PreparedAdminAction $actions,
        private readonly array $grids = [],
        private readonly array $scopedGrids = []
    ) {
    }

    public function prepare(Grid $grid): ?array
    {
        $block = $grid->getChildBlock('grid.export');
        $declared = $this->grids[$grid->getNameInLayout()] ?? null;
        $allowed = $declared ?? [];
        if (!$block) {
            return $grid instanceof Grid\Extended ? $this->prepareExtended($grid, $allowed) : [];
        }
        $types = $block->getData('exportTypes');
        $prepared = $block instanceof Export ? $block->getExportTypes() : false;
        $button = $block->getChildBlock('export_button');
        if (!StockClass::is($block, Export::class)
            || $block->getTemplate() !== 'Magento_Backend::widget/grid/export.phtml'
            || !$button || $grid->getLayout()->getChildNames($block->getNameInLayout()) !== [$button->getNameInLayout()]
            || !is_array($types) || !is_array($prepared) || count($types) !== count($prepared)
        ) {
            return null;
        }

        $exports = [];
        foreach (array_combine(array_keys($types), $prepared) as $key => $option) {
            $path = $declared === null ? ($types[$key]['urlPath'] ?? null) : ($allowed[$key]['route'] ?? null);
            $resource = $declared === null
                ? (is_string($path) ? $this->actions->getResource($block->getUrl($path), 'GET') : null)
                : ($allowed[$key]['resource'] ?? null);
            $label = $types[$key]['label'] ?? null;
            if (!is_string($path) || $path === '' || $resource === null || ($types[$key]['urlPath'] ?? null) !== $path
                || array_diff_key($types[$key], ['urlPath' => true, 'label' => true])
                || !$option instanceof DataObject || (!is_string($label) && !$label instanceof Phrase)
                || (string) $option->getLabel() !== (string) $label
                || $option->getUrl() !== $block->getUrl($path, ['_current' => true])
            ) {
                return null;
            }
            if ($this->authorization->isAllowed($resource)) {
                $exports[] = ['route' => $path, 'label' => (string) $label];
            }
        }

        return $exports;
    }

    private function prepareExtended(Grid\Extended $grid, array $allowed): ?array
    {
        $options = $grid->getExportTypes() ?: [];
        if (!is_array($options) || count($options) !== count($allowed)) {
            return null;
        }

        $exports = [];
        $definitions = array_values($allowed);
        foreach (array_values($options) as $index => $option) {
            $definition = $definitions[$index];
            $path = $definition['route'] ?? null;
            $label = $option instanceof DataObject ? $option->getLabel() : null;
            if (!$path || (!is_string($label) && !$label instanceof Phrase)
                || array_diff_key($option->getData(), ['url' => true, 'label' => true])
                || $option->getUrl() !== $grid->getUrl($path, ['_current' => true])
            ) {
                return null;
            }
            if ($this->authorization->isAllowed($definition['resource'])) {
                $exports[] = ['route' => $path, 'label' => (string) $label];
            }
        }

        return $exports;
    }

    public function withLinks(Grid $grid, array $exports, array $routeParams = []): array
    {
        if (!$exports) {
            return [];
        }
        $filter = $grid->getVarNameFilter();
        $sort = $grid->getVarNameSort();
        $direction = $grid->getVarNameDir();
        $query = [
            $filter => $grid->getParam($filter) ?: '',
            $sort => $grid->getParam($sort, $grid->getData('default_sort')) ?: '',
            $direction => $grid->getParam($direction, $grid->getData('default_dir')) ?: 'desc',
        ];
        if (in_array($grid->getNameInLayout(), $this->scopedGrids, true)) {
            foreach (['website', 'group', 'store'] as $name) {
                $value = $grid->getRequest()->getParam($name);
                if ((is_string($value) || is_int($value)) && preg_match('/\A[1-9]\d{0,9}\z/', (string) $value)) {
                    $query[$name] = $value;
                }
            }
        }

        return array_map(static fn (array $export): array => [
            'label' => $export['label'],
            'url' => $grid->getUrl($export['route'], ['_query' => $query] + $routeParams),
        ], $exports);
    }
}
