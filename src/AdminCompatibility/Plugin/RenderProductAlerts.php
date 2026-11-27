<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Grid\LegacyGrid;
use Hyva\AdminCompatibility\Model\Product\Translator\Alerts;
use Magento\Backend\Block\Widget\Grid\Extended;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Block\Adminhtml\Product\Edit\Tab\Alerts\Price;
use Magento\Catalog\Block\Adminhtml\Product\Edit\Tab\Alerts\Stock;
use Magento\Catalog\Controller\Adminhtml\Product\AlertsPriceGrid;
use Magento\Catalog\Controller\Adminhtml\Product\AlertsStockGrid;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\View\Result\Layout;
use Magento\InventoryProductAlert\Block\Adminhtml\Product\Edit\Tab\Alerts\Stock as InventoryStock;

class RenderProductAlerts
{
    public function __construct(
        private readonly Http $request,
        private readonly ProductRepositoryInterface $products,
        private readonly Alerts $alerts,
        private readonly LegacyGrid $renderer,
        private readonly JsonFactory $json
    ) {
    }

    public function afterExecute(AlertsPriceGrid|AlertsStockGrid $action, mixed $result): mixed
    {
        if (!$result instanceof Layout || !$this->request->isGet() || $this->request->getQuery(Alerts::GRID) !== '1') {
            return $result;
        }
        $response = $this->json->create()->setHeader('Cache-Control', 'private, no-store', true);
        $id = filter_var($this->request->getParam('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $store = filter_var($this->request->getParam('store', '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($id === false || $store === false || !$this->canView($id, $store)) {
            return $response->setHttpResponseCode(404)->setData([]);
        }

        [$name, $classes] = $action instanceof AlertsPriceGrid
            ? ['admin.product.edit.tab.alerts.price', [Price::class]]
            : ['admin.product.edit.tab.alerts.stock', [Stock::class, InventoryStock::class]];
        $layout = $result->getLayout();
        $block = $layout->getBlock($name);
        if (!$block instanceof Extended
            || !in_array($block instanceof InterceptorInterface ? get_parent_class($block) : $block::class, $classes, true)
            || $layout->getChildNames('root') !== [$name]
        ) {
            return $response->setHttpResponseCode(400)->setData([]);
        }
        if ($block instanceof InventoryStock
            && (($this->request->getParam('sorting')['field'] ?? null) === 'stock_name'
                || $this->request->getParam($block->getVarNameSort()) === 'stock_name')
        ) {
            return $response->setHttpResponseCode(400)->setData([]);
        }
        $grid = $this->renderer->prepare($block->setUseAjax(false), $this->request);
        if ($grid === null) {
            return $response->setHttpResponseCode(400)->setData([]);
        }
        if ($block instanceof InventoryStock && isset($grid['columns']['stock_name'])) {
            $grid['columns']['stock_name']['sortable'] = false;
        }
        return $response->setData($grid);
    }

    private function canView(int $id, int $store): bool
    {
        try {
            $product = $this->products->getById($id, false, $store);
            return $product instanceof Product && (!$store || in_array($store, $product->getStoreIds(), false))
                && $this->alerts->enabled($store);
        } catch (NoSuchEntityException) {
            return false;
        }
    }
}
