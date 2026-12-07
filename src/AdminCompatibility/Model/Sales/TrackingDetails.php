<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\AdminStoreScope;
use Hyva\AdminFoundation\Model\Routing\RouteCapabilityInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Api\ShipmentRepositoryInterface;
use Magento\Sales\Api\ShipmentTrackRepositoryInterface;
use Magento\Sales\Controller\Adminhtml\Order\View as OrderView;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Shipment;
use Magento\Sales\Model\Order\Shipment\Track;
use Magento\Shipping\Block\DataProviders\Tracking\DeliveryDateTitle;
use Magento\Shipping\Controller\Adminhtml\Order\Shipment\View as ShipmentView;
use Magento\Shipping\Model\InfoFactory;
use Magento\Shipping\Model\Tracking\Result\Status;

class TrackingDetails implements RouteCapabilityInterface
{
    public const HEADER = 'X-Hyva-Admin-Tracking';
    public const ROUTE = 'hyva_admin_config/tracking/details';

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly OrderRepositoryInterface $orders,
        private readonly ShipmentRepositoryInterface $shipments,
        private readonly ShipmentTrackRepositoryInterface $tracks,
        private readonly InfoFactory $info,
        private readonly DeliveryDateTitle $deliveryTitle,
        private readonly AdminStoreScope $scope
    ) {
    }

    public function prepare(RequestInterface $request): bool
    {
        if (!$request instanceof Http || !$request->isGet()) {
            return false;
        }
        $resource = match ($request->getParam('kind')) {
            'order' => OrderView::ADMIN_RESOURCE,
            'shipment', 'track' => ShipmentView::ADMIN_RESOURCE,
            default => null,
        };

        return $resource !== null && $this->authorization->isAllowed($resource);
    }

    public function getDetails(Http $request): ?array
    {
        $id = $this->id($request->getParam('id'));
        if ($id === null || !$this->prepare($request)) {
            return null;
        }
        try {
            $entity = match ($request->getParam('kind')) {
                'order' => $this->orders->get($id),
                'shipment' => $this->shipments->get($id),
                'track' => $this->tracks->get($id),
            };
            if ((!$entity instanceof Order && !$entity instanceof Shipment && !$entity instanceof Track)
                || (int) $entity->getEntityId() !== $id
            ) {
                return null;
            }
            $shipment = $entity instanceof Shipment ? $entity : null;
            if ($entity instanceof Track) {
                $parentId = $this->id($request->getParam('shipment_id'));
                if ($parentId === null || (int) $entity->getParentId() !== $parentId) {
                    return null;
                }
                $shipment = $entity->getShipment();
                if (!$shipment instanceof Shipment || (int) $shipment->getEntityId() !== $parentId
                    || (int) $shipment->getOrderId() !== (int) $entity->getOrderId()
                ) {
                    return null;
                }
            }
            $stores = $this->scope->storeIds();
            if ($shipment && $stores !== null && !in_array((int) $shipment->getStoreId(), $stores, true)) {
                return null;
            }
            $order = $shipment ? $shipment->getOrder() : $entity;
            if (!$order instanceof Order || !$order->getEntityId()
                || ($shipment && (int) $order->getEntityId() !== (int) $shipment->getOrderId())
                || ($stores !== null && !in_array((int) $order->getStoreId(), $stores, true))
            ) {
                return null;
            }
        } catch (NoSuchEntityException) {
            return null;
        }

        $info = $this->info->create()->setProtectCode($entity->getProtectCode());
        $results = match (true) {
            $entity instanceof Order => $info->setOrderId($id)->getTrackingInfoByOrder(),
            $entity instanceof Shipment => $info->setShipId($id)->getTrackingInfoByShip(),
            default => $info->setTrackId($id)->getTrackingInfoByTrackId(),
        };

        $groups = [];
        foreach ($results as $shipment => $tracks) {
            $rows = [];
            foreach ($tracks as $track) {
                $rows[] = $this->prepareResult($track);
            }
            $groups[] = ['shipment' => $entity instanceof Track ? '' : (string) $shipment, 'tracks' => $rows];
        }

        return ['groups' => $groups, 'info' => $info];
    }

    private function prepareResult(mixed $result): array
    {
        $row = ['number' => '', 'carrier' => '', 'error' => '', 'summary' => '', 'url' => '',
            'fields' => [], 'date' => '', 'time' => '', 'dateLabel' => '', 'progress' => []];
        if (is_array($result)) {
            $row['number'] = $this->text($result['number'] ?? '');
            $row['carrier'] = $this->text($result['title'] ?? '');
            return $row;
        }
        if ($result instanceof Phrase || is_string($result)) {
            $row['summary'] = (string) $result;
            return $row;
        }
        if (!$result instanceof DataObject) {
            $row['error'] = (string) __('Tracking information is currently unavailable.');
            return $row;
        }

        $row['number'] = $this->text($result->getTracking());
        $row['carrier'] = $this->text($result->getCarrierTitle());
        if ($result->getErrorMessage()) {
            $row['error'] = (string) __('Tracking information is currently unavailable.');
        } elseif ($result->getTrackSummary()) {
            $row['summary'] = $this->text($result->getTrackSummary());
        } elseif ($result->getUrl()) {
            $url = $this->text($result->getUrl());
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Inspect the full authority before accepting a carrier link.
            $parts = parse_url($url);
            if (!filter_var($url, FILTER_VALIDATE_URL) || !$parts
                || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
                || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            ) {
                $row['error'] = (string) __('Tracking information is currently unavailable.');
            } else {
                $row['url'] = $url;
            }
        } else {
            foreach (['getStatus' => __('Status'), 'getSignedby' => __('Signed by'),
                'getDeliveryLocation' => __('Delivered to'), 'getShippedDate' => __('Shipped or billed on'),
                'getService' => __('Service Type'), 'getWeight' => __('Weight')] as $getter => $label) {
                $value = $this->text($result->$getter());
                if ($value !== '') {
                    $row['fields'][] = [(string) $label, $value];
                }
            }
            $row['date'] = $this->text($result->getDeliverydate());
            $row['time'] = $this->text($result->getDeliverytime());
            $row['dateLabel'] = $result instanceof Status ? (string) $this->deliveryTitle->getTitle($result) : '';
        }
        $progress = $result->getProgressdetail() ?: [];
        if (!is_array($progress)) {
            return $row;
        }
        foreach ($progress as $detail) {
            if (!is_array($detail)) {
                continue;
            }
            $row['progress'][] = array_map($this->text(...), [
                $detail['deliverylocation'] ?? '', $detail['deliverydate'] ?? '',
                $detail['deliverytime'] ?? '', $detail['activity'] ?? '',
            ]);
        }

        return $row;
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
    }

    private function id(mixed $value): ?int
    {
        return (is_int($value) || is_string($value)) && preg_match('/\A[1-9]\d{0,9}\z/', (string) $value)
            ? (int) $value
            : null;
    }
}
