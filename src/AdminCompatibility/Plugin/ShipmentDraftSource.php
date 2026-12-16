<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Inventory\InventorySources;
use Hyva\AdminCompatibility\Model\Sales\DocumentFormDraft;
use Hyva\AdminCompatibility\Model\Sales\ShipmentSourcePage;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\RedirectInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\ManagerInterface;
use Magento\InventoryApi\Api\GetSourcesAssignedToStockOrderedByPriorityInterface;
use Magento\InventorySalesApi\Model\StockByWebsiteIdResolverInterface;
use Magento\InventoryShippingAdminUi\Model\IsOrderSourceManageable;
use Magento\InventoryShippingAdminUi\Model\IsWebsiteInMultiSourceMode;
use Magento\InventoryShippingAdminUi\Observer\NewShipmentLoadBefore;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Shipping\Controller\Adminhtml\Order\Shipment\NewAction;

class ShipmentDraftSource
{
    public function __construct(
        private readonly DocumentFormDraft $drafts,
        private readonly OrderRepositoryInterface $orders,
        private readonly InventorySources $inventory,
        private readonly RedirectInterface $redirect,
        private readonly ManagerInterface $messages,
        private readonly AuthorizationInterface $authorization
    ) {
    }

    public function aroundExecute(NewShipmentLoadBefore $subject, callable $proceed, Observer $observer): void
    {
        $request = $observer->getEvent()->getRequest();
        $action = $observer->getEvent()->getControllerAction();
        if (!$request instanceof Http || !$request->isGet()
            || !$action instanceof NewAction
            || !$this->authorization->isAllowed(NewAction::ADMIN_RESOURCE)
            || !($draft = $this->drafts->forRequest($request, 'shipment'))
        ) {
            $proceed($observer);
            return;
        }

        $id = (int) $request->getParam('order_id');
        $request->setParam('sourceCode', '');
        $request->setParam('items', []);
        try {
            $order = $this->orders->get($id);
        } catch (NoSuchEntityException) {
            $proceed($observer);
            return;
        }
        if (!$order instanceof Order || !$order->canShip()) {
            $proceed($observer);
            return;
        }

        $website = (int) $order->getStore()->getWebsiteId();
        $source = $draft['sourceCode'];
        if ($source !== null) {
            $stock = $this->inventory->get(StockByWebsiteIdResolverInterface::class)->execute($website);
            $sources = $this->inventory->get(GetSourcesAssignedToStockOrderedByPriorityInterface::class);
            foreach ($sources->execute((int) $stock->getStockId()) as $candidate) {
                if ($candidate->isEnabled() && $candidate->getSourceCode() === $source) {
                    $request->setParam('sourceCode', $source);
                    return;
                }
            }
            $this->messages->addErrorMessage(__('The selected source is no longer available. Review the shipment quantities.'));
        }
        if ($this->inventory->get(IsWebsiteInMultiSourceMode::class)->execute($website)
            && $this->inventory->get(IsOrderSourceManageable::class)->execute($order)
        ) {
            $this->redirect->redirect($action->getResponse(), ShipmentSourcePage::ROUTE, [
                'order_id' => $id,
                '_query' => [DocumentFormDraft::retryParam('shipment') => $draft['token']],
            ]);
            return;
        }

        $proceed($observer);
    }
}
