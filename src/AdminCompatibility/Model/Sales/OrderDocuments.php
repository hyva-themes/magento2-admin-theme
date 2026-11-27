<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\Grid\SalesBulkActions;
use Hyva\AdminCompatibility\Model\Grid\UiExports;
use Hyva\AdminCompatibility\Model\Grid\UiListingFactory;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Sales\Block\Adminhtml\Order\View\Tab\Creditmemos;
use Magento\Sales\Block\Adminhtml\Order\View\Tab\Invoices;
use Magento\Sales\Block\Adminhtml\Order\View\Tab\Shipments;
use Magento\Sales\Model\Order;

class OrderDocuments
{
    private const TABS = [
        'order_invoices' => [Invoices::class, 'invoice', 'Magento_Sales::sales_invoice'],
        'order_shipments' => [Shipments::class, 'shipment', 'Magento_Sales::shipment'],
        'order_creditmemos' => [Creditmemos::class, 'creditmemo', 'Magento_Sales::sales_creditmemo'],
    ];

    public function __construct(
        private readonly UiListingFactory $listings,
        private readonly AuthorizationInterface $authorization,
        private readonly SalesBulkActions $bulkActions,
        private readonly UiExports $exports
    ) {
    }

    public static function resource(string $namespace): ?string
    {
        foreach (self::TABS as [, $type, $resource]) {
            if ($namespace === self::namespace($type)) {
                return $resource;
            }
        }

        return null;
    }

    public function prepare(LayoutInterface $layout, Order $order, Http $request): ?array
    {
        $active = $request->getParam('active_tab');
        $tabs = $grid = [];
        $scope = ['order_id' => (int) $order->getId()];
        foreach (self::TABS as $key => [$class, $type, $resource]) {
            if (!$this->authorization->isAllowed($resource)) {
                continue;
            }
            $tab = $layout->getBlock("sales_order_$type.grid.container");
            if (!$tab instanceof $class || !in_array($tab::class, [$class, $class . '\\Interceptor'], true)) {
                if ($key === $active) {
                    return null;
                }
                continue;
            }
            if (!$tab->canShowTab() || $tab->isHidden()) {
                continue;
            }
            $params = $scope + ['active_tab' => $key];
            $label = $tab->getTabLabel();
            $tabs[$key] = ['url' => $tab->getUrl('sales/order/view', $params), 'label' => $label];
            if ($key !== $active) {
                continue;
            }

            $listing = $this->listings->create([
                'namespace' => self::namespace($type),
                'resource' => $resource,
                'exports' => $this->exports,
                'bulkActions' => $this->bulkActions,
                'bulk' => ['id' => 'entity_id'],
            ]);
            if (!$listing->prepare($request, $scope)) {
                return null;
            }
            $grid = $listing->getGrid() + ['routeParams' => $params, 'listingLabel' => $label];
        }

        return ['documentTabs' => $tabs, 'documentTab' => $grid ? $active : '', 'documentGrid' => $grid];
    }

    private static function namespace(string $type): string
    {
        return "sales_order_view_{$type}_grid";
    }
}
