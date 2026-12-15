<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Inventory\InventorySources;
use Hyva\AdminCompatibility\Model\Sales\BundleShipmentSourceSelection;
use Hyva\AdminCompatibility\Model\Sales\ShipmentSourcePage;
use Hyva\AdminFoundation\Model\Value;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\InventoryShippingAdminUi\Controller\Adminhtml\SourceSelection\Validate;
use Magento\InventoryShippingAdminUi\Model\IsWebsiteInMultiSourceMode;
use Magento\Sales\Api\OrderRepositoryInterfaceFactory;
use Magento\Sales\Model\Order;
use Magento\Shipping\Controller\Adminhtml\Order\Shipment\NewAction;
use Magento\Shipping\Controller\Adminhtml\Order\Shipment\Save;
use Psr\Log\LoggerInterface;

class BundleShipmentSelection
{
    public const MARKER = 'hyva_admin_bundle_source';

    public function __construct(
        private readonly OrderRepositoryInterfaceFactory $orders,
        private readonly BundleShipmentSourceSelection $selection,
        private readonly InventorySources $inventory,
        private readonly AuthorizationInterface $authorization,
        private readonly Validator $formKey,
        private readonly LockManagerInterface $locks,
        private readonly JsonFactory $json,
        private readonly RedirectFactory $redirect,
        private readonly ManagerInterface $messages,
        private readonly LoggerInterface $logger,
        private readonly CurrentTheme $currentTheme
    ) {
    }

    public function aroundExecute(Validate|NewAction|Save $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        if (!$request instanceof Http) {
            return $proceed();
        }
        $marked = $request->getParam(self::MARKER) !== null;
        if (!$marked && (!$this->currentTheme->isSwitchedOn() || $action instanceof Validate || !$request->isPost() || !$request->getParam('sourceCode'))) {
            return $proceed();
        }
        $id = Value::id($request->getParam('order_id'), true) ?? 0;
        try {
            $order = $id ? $this->orders->create()->get($id) : null;
        } catch (NoSuchEntityException) {
            $order = null;
        }
        // Multi-source first: the selection (an MSI-only proxy) is not built on a store without MSI.
        if (!$order instanceof Order || !$this->isMultiSource($order) || !$this->selection->hasTogetherBundles($order)) {
            return $marked ? $this->reject($action, $request, $id) : $proceed();
        }

        $source = $request->getPostValue('sourceCode');
        if (!$request->isPost() || !$this->authorization->isAllowed(Validate::ADMIN_RESOURCE)
            || !$this->formKey->validate($request) || ($marked && $request->getPostValue(self::MARKER) !== '1')
            || !is_string($source) || $source === '' || $source !== $request->getParam('sourceCode')
            || $request->getParam('shipment_id')
        ) {
            return $this->reject($action, $request, $id);
        }

        $lock = $action instanceof Save ? 'hyva_admin_bundle_shipment_' . $id : null;
        if ($lock && !$this->locks->lock($lock, 0)) {
            return $this->reject($action, $request, $id);
        }
        try {
            try {
                if ($lock) {
                    $order = $this->orders->create()->get($id);
                }
                $quantities = $action instanceof Save ? $this->saveQuantities($request)
                    : $this->allocationQuantities($request, $source, $marked);
                $valid = $order instanceof Order && $order->canShip() && $quantities && array_filter($quantities)
                    && $this->selection->permits($order, $source, $quantities);
            } catch (\Exception $error) {
                $this->logger->debug('Cannot verify bundle shipment quantities.', ['exception' => $error]);
                $valid = false;
            }

            return $valid ? $proceed() : $this->reject($action, $request, $id);
        } finally {
            if ($lock) {
                $this->locks->unlock($lock);
            }
        }
    }

    private function isMultiSource(Order $order): bool
    {
        return $this->inventory->has(IsWebsiteInMultiSourceMode::class)
            && $this->inventory->get(IsWebsiteInMultiSourceMode::class)->execute((int) $order->getStore()->getWebsiteId());
    }

    private function allocationQuantities(Http $request, string $source, bool $marked): ?array
    {
        $rows = $request->getPostValue('items');
        if (!is_array($rows) || $rows !== $request->getParam('items') || ($marked && !array_is_list($rows))) {
            return null;
        }
        $quantities = [];
        foreach ($rows as $row) {
            $id = Value::id($row['orderItemId'] ?? null, true) ?? 0;
            $entries = $row['sources'] ?? null;
            $remaining = $this->quantity($row['qtyToShip'] ?? null);
            if (!$id || isset($quantities[$id]) || !is_array($entries) || $remaining === null
                || ($marked && (!array_is_list($entries) || count($entries) !== 1
                    || !is_string($row['sku'] ?? null) || !in_array($row['isManageStock'] ?? null, ['0', '1', 0, 1], true)))
            ) {
                return null;
            }
            $selected = null;
            foreach ($entries as $entry) {
                if (($entry['sourceCode'] ?? null) !== $source) {
                    continue;
                }
                $qty = $this->quantity($entry['qtyToDeduct'] ?? null);
                if ($selected !== null || $qty === null || ($marked && ($qty <= 0
                    || $this->quantity($entry['qtyAvailable'] ?? null) === null))
                ) {
                    return null;
                }
                $selected = $qty;
            }
            if ($marked && $selected === null) {
                return null;
            }
            $quantities[$id] = $entries ? ($selected ?? 0) : $remaining;
        }

        return $quantities;
    }

    private function saveQuantities(Http $request): ?array
    {
        $shipment = $request->getPostValue('shipment');
        if (!is_array($shipment) || $shipment !== $request->getParam('shipment') || !is_array($shipment['items'] ?? null)) {
            return null;
        }
        $quantities = [];
        foreach ($shipment['items'] as $key => $quantity) {
            $id = Value::id($key, true) ?? 0;
            $qty = $this->quantity($quantity);
            if (!$id || isset($quantities[$id]) || $qty === null) {
                return null;
            }
            $quantities[$id] = $qty;
        }

        return $quantities;
    }

    private function quantity(mixed $value): ?float
    {
        return is_numeric($value) && is_finite((float) $value) && (float) $value >= 0 ? (float) $value : null;
    }

    private function reject(Validate|NewAction|Save $action, Http $request, int $id): mixed
    {
        $message = __('The shipment quantities could not be verified. Review the current source availability and try again.');
        if ($action instanceof Validate) {
            return $this->json->create()->setData(['error' => true, 'messages' => [(string) $message]]);
        }
        if ($action instanceof Save && $request->isAjax()) {
            return $this->json->create()->setData(['error' => true, 'message' => (string) $message]);
        }
        $this->messages->addErrorMessage($message);

        return $id ? $this->redirect->create()->setPath(ShipmentSourcePage::ROUTE, ['order_id' => $id])
            : $this->redirect->create()->setPath('sales/order/index');
    }
}
