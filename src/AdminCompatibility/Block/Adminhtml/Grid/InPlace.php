<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Block\Adminhtml\Grid;

use Hyva\AdminCompatibility\Model\Grid\LegacyColumns;
use Hyva\AdminCompatibility\Model\Grid\LegacyGrid;
use Hyva\AdminCompatibility\Model\Grid\LegacyGridInput;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\Grid\SourceInterface;
use Magento\Backend\Block\Widget\Grid;
use Magento\Framework\App\Request\Http;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Context;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Layout\ProcessorFactory;
use Psr\Log\LoggerInterface;

class InPlace extends AbstractBlock implements SourceInterface
{
    private array $grid = [];

    public function __construct(
        Context $context,
        private readonly LegacyLayoutFactory $layouts,
        private readonly ProcessorFactory $updates,
        private readonly LegacyGrid $translator,
        private readonly LegacyColumns $columns,
        private readonly LegacyGridInput $input,
        private readonly LoggerInterface $logger,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    protected function _toHtml()
    {
        $original = $this->getChildBlock('original');
        $native = $this->getChildBlock('native');
        $request = $this->getRequest();
        if ($request instanceof Http && $request->isGet() && !$request->isAjax()
            && !$request->getParam('ajax') && !$request->getHeader('X-Hyva-Admin-Grid')
        ) {
            $nativeParams = array_intersect_key($request->getParams(), array_flip(['search', 'filters', 'sorting', 'paging', 'grid_reset']));
            if (!$original instanceof Grid || !in_array($original::class, [Grid::class, Grid::class . '\\Interceptor'], true)
                || !$native instanceof Template
            ) {
                unset($nativeParams['grid_reset']);
                $active = array_filter($nativeParams, static fn (mixed $value): bool => !in_array($value, [null, '', []], true));
                return $active ? $this->unavailableQuery(false) : $this->getChildHtml('original');
            }
            $stockKeys = [$original->getVarNameFilter(), $original->getVarNameSort(), $original->getVarNameDir(),
                $original->getVarNamePage(), $original->getVarNameLimit()];
            if ($nativeParams && array_intersect($stockKeys, array_keys($request->getParams()))) {
                return $this->unavailableQuery();
            }
            try {
                // A declined translation may already have loaded the collection or changed its filters.
                $page = $this->getLayout()->getUpdate();
                $update = $this->updates->create(['theme' => $page->getTheme(), 'cacheSuffix' => 'hyva_in_place_grid']);
                $update->load([$page->getPageLayout() ?: 'admin-1column', ...$page->getHandles()]);
                $probe = $this->layouts->create(['cacheable' => false]);
                $probe->prepare($update);
                $grid = $probe->getBlock($original->getNameInLayout());
                if ($grid instanceof Grid) {
                    $this->grid = $this->translator->prepare($grid, $request) ?? [];
                }
                if ($this->grid) {
                    $native->setData('view_model', $this)->setData('page_navigation', true);
                    return $this->getChildHtml('native');
                }
                if ($nativeParams) {
                    return $this->renderOriginalQuery($original, $request);
                }
            } catch (\Throwable $error) {
                $this->logger->debug('Cannot translate the embedded grid ' . $original->getNameInLayout(), ['exception' => $error]);
                if ($nativeParams) {
                    return $this->unavailableQuery();
                }
            }
        }
        return $this->getChildHtml('original');
    }

    public function getGrid(): array
    {
        return $this->grid;
    }

    private function renderOriginalQuery(Grid $original, Http $request): string
    {
        $filters = $request->getParam('filters', []);
        $sort = $request->getParam('sorting', []);
        if (!is_array($filters) || !is_array($sort)) {
            return $this->unavailableQuery();
        }
        $requested = array_keys($filters);
        if (isset($sort['field'])) {
            $requested[] = $sort['field'];
        }
        $metadata = $requested ? $this->columns->translate($original, requested: $requested) : ['columns' => [], 'filters' => []];
        if ($metadata === null || array_diff_key($filters, $metadata['filters'])
            || (isset($sort['field']) && (!is_string($sort['field']) || empty($metadata['columns'][$sort['field']]['sortable'])))
        ) {
            return $this->unavailableQuery();
        }
        $changes = $this->input->requestParams($original, $request, $metadata['columns'], $metadata['filters']);
        if ($changes === null) {
            return $this->unavailableQuery();
        }
        $previous = array_fill_keys(array_keys($changes), null);
        try {
            $request->setParams($changes);
            return $this->getChildHtml('original');
        } finally {
            $request->setParams($previous);
        }
    }

    private function unavailableQuery(bool $resetStockGrid = true): string
    {
        $url = $this->getUrl('*/*/*', $resetStockGrid ? ['_query' => ['grid_reset' => 1]] : []);
        return '<p role="alert">' . $this->_escaper->escapeHtml(__('This grid cannot apply the requested search, filters, sorting, or page.'))
            . ' <a href="' . $this->_escaper->escapeUrl($url) . '">'
            . $this->_escaper->escapeHtml(__('Reset grid')) . '</a></p>';
    }
}
