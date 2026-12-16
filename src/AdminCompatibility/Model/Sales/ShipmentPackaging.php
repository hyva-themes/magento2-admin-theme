<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Sales\Model\Order\Shipment;
use Magento\Shipping\Block\Adminhtml\Order\Packaging;
use Magento\Shipping\Block\Adminhtml\View\Form;
use Magento\Shipping\Controller\Adminhtml\Order\Shipment\CreateLabel;
use Magento\Shipping\Controller\Adminhtml\Order\Shipment\PrintLabel;
use Magento\Shipping\Controller\Adminhtml\Order\Shipment\PrintPackage;
use Magento\Shipping\Controller\Adminhtml\Order\Shipment\Save;
use Magento\Shipping\Helper\Carrier as CarrierHelper;
use Magento\Shipping\Model\CarrierFactory;
use Magento\Usps\Model\Carrier as Usps;
use Magento\Usps\Model\Source\Size as UspsSize;

class ShipmentPackaging
{
    private const CARRIERS = [
        'dhl' => \Magento\Dhl\Model\Carrier::class,
        'fedex' => \Magento\Fedex\Model\Carrier::class,
        'ups' => \Magento\Ups\Model\Carrier::class,
        'usps' => Usps::class,
    ];

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly CarrierFactory $carrierFactory
    ) {
    }

    public function prepare(Shipment $shipment, LayoutInterface $layout): ?array
    {
        $form = $layout->getBlock('form');
        $popup = $this->popup($shipment, $layout);
        $packed = $layout->getBlock('shipment_packed');
        if (!$form instanceof Form || !$this->matches($form, Form::class)
            || $form->getTemplate() !== 'Magento_Shipping::view/form.phtml' || $form->getShipment() !== $shipment
            || !$popup
            || !$packed instanceof Packaging || !$this->matches($packed, Packaging::class)
            || $packed->getTemplate() !== 'Magento_Shipping::order/packaging/packed.phtml' || $packed->getShipment() !== $shipment
            || $layout->getChildNames('shipment_packed')
        ) {
            return null;
        }

        $packages = $packed->getPackages() ? $this->packages($packed) : [];
        $create = $this->authorization->isAllowed(CreateLabel::ADMIN_RESOURCE) && $form->canCreateShippingLabel()
            ? $this->creation($shipment, $popup) : [];
        if ($packages === null || $create === null) {
            return null;
        }

        $labelUrl = $shipment->getShippingLabel() && $this->authorization->isAllowed(PrintLabel::ADMIN_RESOURCE)
            ? $form->getUrl('adminhtml/order_shipment/printLabel', ['shipment_id' => $shipment->getId()]) : '';
        $printUrl = $packages && $this->authorization->isAllowed(PrintPackage::ADMIN_RESOURCE) ? $packed->getPrintButton() : '';

        return $packages || $labelUrl || $create ? compact('packages', 'labelUrl', 'printUrl', 'create') : [];
    }

    public function prepareDraft(Shipment $shipment, LayoutInterface $layout, array $rows): ?array
    {
        if (!$this->authorization->isAllowed(Save::ADMIN_RESOURCE)) {
            return [];
        }
        $popup = $this->popup($shipment, $layout);
        $create = $popup ? $this->creation($shipment, $popup) : null;
        if ($create === null) {
            return null;
        }
        $quantities = array_column($rows, 'qty', 'orderItemId');
        if (count($quantities) !== count($create['items'])) {
            return null;
        }
        foreach ($create['items'] as $id => $item) {
            if (!isset($quantities[$id]) || (float) $quantities[$id] !== $item['qty']) {
                return null;
            }
        }

        return [
            'create' => $create,
            'returnUrl' => $popup->getUrl('sales/order/view', ['order_id' => $shipment->getOrderId()]),
        ];
    }

    private function popup(Shipment $shipment, LayoutInterface $layout): ?Packaging
    {
        $popup = $layout->getBlock('shipment_packaging');

        return $popup instanceof Packaging && $this->matches($popup, Packaging::class)
            && $popup->getTemplate() === 'Magento_Shipping::order/packaging/popup.phtml' && $popup->getShipment() === $shipment
            && !$layout->getChildNames('shipment_packaging') ? $popup : null;
    }

    private function matches(object $block, string $stock): bool
    {
        return in_array(get_class($block), [$stock, $stock . '\\Interceptor'], true);
    }

    private function creation(Shipment $shipment, Packaging $block): ?array
    {
        $carrierCode = $shipment->getOrder()->getShippingMethod(true)->getCarrierCode();
        if (!isset(self::CARRIERS[$carrierCode]) || !class_exists(self::CARRIERS[$carrierCode])) {
            return null;
        }
        $carrier = $this->carrierFactory->create($carrierCode);
        if (!$carrier || !$this->matches($carrier, self::CARRIERS[$carrierCode])) {
            return null;
        }

        $sizes = [];
        if ($block->isDisplayGirthValue()) {
            if (!$carrier instanceof Usps || !$this->matches($block->getSourceSizeModel(), UspsSize::class)) {
                return null;
            }
            if ($block->isGirthAllowed()) {
                $sizes = array_column($block->getSourceSizeModel()->toOptionArray(), 'label', 'value');
                if (array_keys($sizes) !== ['REGULAR', 'LARGE'] || !$this->options($sizes)) {
                    return null;
                }
            }
        }

        $config = json_decode($block->getConfigDataJson(), true, flags: JSON_THROW_ON_ERROR);
        $containers = $block->getContainers();
        $confirmations = $block->getDeliveryConfirmationTypes();
        $contents = $block->getContentTypes();
        $customizable = $config['customizable'] ?? null;
        if (!$this->options($containers) || !$this->options($confirmations) || !$this->options($contents)
            || !is_array($customizable) || !is_string($config['createLabelUrl'] ?? null) || !$config['createLabelUrl']
        ) {
            return null;
        }
        $items = [];
        foreach ($shipment->getAllItems() as $shipmentItem) {
            $item = $shipmentItem->getOrderItem();
            if (!$item) {
                return null;
            }
            $hasParent = $item->getParentItemId() || $item->getParentItem();
            if ($shipmentItem->getIsVirtual() || (bool) $item->isShipSeparately() !== $hasParent) {
                continue;
            }
            $id = (int) $item->getId();
            $qty = $config['shipmentItemsQty'][$id] ?? 0;
            if (!is_numeric($qty) || $qty <= 0 || isset($items[$id])) {
                return null;
            }
            $items[$id] = [
                'name' => (string) $config['shipmentItemsName'][$id],
                'price' => (string) $config['shipmentItemsPrice'][$id],
                'weight' => (string) $config['shipmentItemsWeight'][$id],
                'product_id' => (int) $config['shipmentItemsProductId'][$id],
                'order_item_id' => (int) $config['shipmentItemsOrderItemId'][$id],
                'qty' => (float) $qty,
                'decimal' => (bool) $item->getIsQtyDecimal(),
            ];
        }
        if (!$items) {
            return null;
        }
        $customs = $block->displayCustomsValue();

        return [
            'url' => $config['createLabelUrl'],
            'items' => $items,
            'containers' => $containers,
            'sizes' => $sizes,
            'sizeContainers' => $sizes ? [Usps::CONTAINER_NONRECTANGULAR, Usps::CONTAINER_RECTANGULAR, Usps::CONTAINER_VARIABLE] : [],
            'girthContainers' => $sizes ? [Usps::CONTAINER_NONRECTANGULAR, Usps::CONTAINER_VARIABLE] : [],
            'confirmations' => $confirmations,
            'contents' => $contents,
            'customs' => $customs,
            'currency' => $customs ? (string) $block->getCustomValueCurrencyCode() : '',
            'customizable' => array_map('strval', array_values($customizable)),
            'dimensionsRequired' => (bool) array_intersect($customizable, ['N', 'D']),
        ];
    }

    private function options(mixed $options): bool
    {
        return is_array($options) && !array_filter($options, static fn ($label) => !is_string($label) && !$label instanceof \Stringable);
    }

    private function packages(Packaging $block): ?array
    {
        $carrier = $block->getData('carrierHelper');
        if (!$carrier instanceof CarrierHelper || !is_array($block->getPackages())) {
            return null;
        }
        $customs = $block->displayCustomsValue();
        $packages = [];
        foreach ($block->getPackages() as $package) {
            if (!is_array($package) || array_diff(array_keys($package), ['params', 'items'])
                || !is_array($package['params'] ?? null) || !is_array($package['items'] ?? null)
            ) {
                return null;
            }
            $params = $package['params'];
            if (array_diff(array_keys($params), ['container', 'customs_value', 'weight', 'length', 'width', 'height',
                'weight_units', 'dimension_units', 'content_type', 'content_type_other', 'size', 'girth',
                'girth_dimension_units', 'delivery_confirmation'
            ]) || array_filter($params, static fn ($value) => $value !== null && !is_scalar($value))) {
                return null;
            }
            $weight = trim(($params['weight'] ?? '') . ' ' . $carrier->getMeasureWeightName($params['weight_units'] ?? ''));
            $fields = [
                [(string) __('Type'), $block->getContainerTypeByCode($params['container'] ?? '') ?: ($params['container'] ?? '')],
                [(string) __('Total Weight'), $weight],
            ];
            if ($customs) {
                $fields[] = [(string) __('Customs Value'), $block->displayCustomsPrice($params['customs_value'] ?? 0)];
            }
            $unit = $carrier->getMeasureDimensionName($params['dimension_units'] ?? '');
            foreach (['length' => __('Length'), 'width' => __('Width'), 'height' => __('Height')] as $key => $label) {
                if (isset($params[$key]) && $params[$key] !== '') {
                    $fields[] = [(string) $label, trim($params[$key] . ' ' . $unit)];
                }
            }
            if (!empty($params['size'])) {
                $fields[] = [(string) __('Size'), ucfirst(strtolower((string) $params['size']))];
            }
            if (!empty($params['girth'])) {
                $fields[] = [(string) __('Girth'), trim($params['girth'] . ' ' . $carrier->getMeasureDimensionName($params['girth_dimension_units'] ?? ''))];
            }
            if (isset($params['delivery_confirmation']) && $params['delivery_confirmation'] !== '') {
                $fields[] = [(string) __('Delivery Confirmation'), $block->getDeliveryConfirmationTypeByCode($params['delivery_confirmation'])];
            }
            if (!empty($params['content_type'])) {
                $fields[] = [(string) __('Contents'), $params['content_type'] === 'OTHER'
                    ? ($params['content_type_other'] ?? '') : $block->getContentTypeByCode($params['content_type'])];
            }

            $items = [];
            foreach ($package['items'] as $item) {
                if (!is_array($item) || array_diff(array_keys($item), ['qty', 'customs_value', 'price', 'name', 'weight', 'product_id', 'order_item_id'])
                    || array_filter($item, static fn ($value) => $value !== null && !is_scalar($value))
                    || !isset($item['name'], $item['qty']) || !is_numeric($item['qty'])
                ) {
                    return null;
                }
                $items[] = [
                    'name' => (string) $item['name'], 'qty' => $item['qty'] * 1, 'weight' => $item['weight'] ?? '',
                    'ordered' => !empty($item['order_item_id']) && $block->getShipment()->getOrder()->getItemById($item['order_item_id'])
                        ? $block->getQtyOrderedItem($item['order_item_id']) : '',
                    'customs' => $customs ? $block->displayCustomsPrice($item['customs_value'] ?? 0) : '',
                ];
            }
            $packages[] = ['fields' => $fields, 'items' => $items, 'customs' => $customs];
        }

        return $packages;
    }
}
