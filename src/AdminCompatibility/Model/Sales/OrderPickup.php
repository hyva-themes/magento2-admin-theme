<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Backend\Model\Session;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Serialize\Serializer\Serialize;
use Magento\Framework\View\LayoutInterface;
use Magento\InventoryApi\Api\SourceRepositoryInterface;
use Magento\InventoryInStorePickupSales\Model\Order\GetPickupLocationCode;
use Magento\InventoryInStorePickupSalesAdminUi\Block\Adminhtml\Order\View\ReadyForPickup;
use Magento\InventoryInStorePickupSalesAdminUi\Controller\Adminhtml\Order\NotifyPickup;
use Magento\InventoryInStorePickupSalesAdminUi\Model\IsRenderReadyForPickupButtonFactory;
use Magento\Sales\Block\Adminhtml\Order\View;
use Magento\Sales\Model\Order;

class OrderPickup
{
    public const PROOF = 'hyva_admin_pickup';
    public const STOCK_BUTTON = 'sales_order_ready_for_pickup-ready_for_pickup_button';
    private const STOCK_BLOCK = 'sales_order_ready_for_pickup';

    public function __construct(
        private readonly GetPickupLocationCode $locationCode,
        private readonly SourceRepositoryInterface $sources,
        private readonly AuthorizationInterface $authorization,
        private readonly IsRenderReadyForPickupButtonFactory $eligibility,
        private readonly Session $session,
        private readonly Serialize $serializer
    ) {
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Order details check for pickup before loading optional pickup dependencies.
    public static function matches(Order $order): bool
    {
        return $order->getShippingMethod() === 'instore_pickup';
    }

    public function location(Order $order): string
    {
        $code = self::matches($order) ? (string) $this->locationCode->execute($order) : '';
        if ($code === '') {
            return '';
        }
        try {
            return (string) $this->sources->get($code)->getName() ?: $code;
        } catch (NoSuchEntityException) {
            return $code;
        }
    }

    public function action(View $view, LayoutInterface $layout): ?array
    {
        $order = $view->getOrder();
        $pickup = $layout->getBlock(self::STOCK_BLOCK);
        $button = $layout->getBlock(self::STOCK_BUTTON);
        if (!self::matches($order)) {
            return $button ? null : [];
        }
        if (!$pickup instanceof ReadyForPickup
            || !in_array($pickup::class, [ReadyForPickup::class, ReadyForPickup::class . '\\Interceptor'], true)
            || !$this->locationCode->execute($order)
        ) {
            return null;
        }
        if (!$this->eligible($order)) {
            return $button ? null : [];
        }
        if (!$button instanceof ToolbarButton || $button->getContext() !== $pickup
            || !($item = $button->getButtonItem()) || !$pickup->canRender($item)
            || $item->getId() !== 'ready_for_pickup' || $item->getClass() !== 'action-default ready-for-pickup'
            || $item->getDataAttribute()
        ) {
            return null;
        }

        $shipped = (bool) $order->getShipmentsCollection()->getSize();
        $message = $shipped ? __('Are you sure you want to notify the customer that order is ready for pickup?')
            : __('Are you sure you want to notify the customer that order is ready for pickup and create shipment?');
        $url = $view->getUrl('sales/order/notifyPickup');
        $escaped = $view->escapeJs($view->escapeHtml($message));
        if ($item->getOnclick() !== "confirmSetLocation('$escaped', '$url')") {
            return null;
        }

        return [
            'label' => (string) $item->getLabel(), 'message' => (string) $message, 'post' => false, 'neutral' => true,
            'url' => $view->getUrl('sales/order/notifyPickup', ['_query' => [self::PROOF => $this->proof($order, $shipped)]]),
        ];
    }

    public function consume(Order $order, string $proof): bool
    {
        $key = $this->key($order);
        $pending = $this->session->getData($key);
        if (!$this->eligible($order) || !is_string($pending['proof'] ?? null) || !hash_equals($pending['proof'], $proof)
            || ($pending['state'] ?? null) !== $this->state($order, (bool) $order->getShipmentsCollection()->getSize())
        ) {
            return false;
        }
        $this->session->unsetData($key);

        return true;
    }

    private function eligible(Order $order): bool
    {
        return $this->authorization->isAllowed(NotifyPickup::ADMIN_RESOURCE) && self::matches($order)
            && $this->eligibility->create()->execute($order);
    }

    private function proof(Order $order, bool $shipped): string
    {
        $key = $this->key($order);
        $state = $this->state($order, $shipped);
        $pending = $this->session->getData($key);
        if (!is_string($pending['proof'] ?? null) || ($pending['state'] ?? null) !== $state) {
            $pending = ['proof' => bin2hex(random_bytes(16)), 'state' => $state];
            $this->session->setData($key, $pending);
        }

        return $pending['proof'];
    }

    private function key(Order $order): string
    {
        return self::PROOF . '_' . $order->getId();
    }

    private function state(Order $order, bool $shipped): string
    {
        return hash('sha256', $this->serializer->serialize([
            $order->getStoreId(), $order->getState(), $order->getStatus(), $order->getCustomerEmail(),
            $this->locationCode->execute($order), $shipped,
        ]));
    }
}
