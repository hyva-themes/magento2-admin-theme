<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Catalog\Helper\Image;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Sales\Model\Order;

/**
 * Product thumbnails for the items of the invoice, shipment or credit memo being created, as the order page's item list
 * shows them ({@see OrderOverview}: the product's thumbnail or small image, 88px for a 40px tile). The order page's
 * document dialogs print them beside each item (order/create-dialog.phtml).
 */
class OrderItemImage implements ArgumentInterface
{
    private const DOCUMENTS = [
        'invoice' => 'current_invoice',
        'shipment' => 'current_shipment',
        'creditmemo' => 'current_creditmemo',
    ];

    public function __construct(
        private readonly Image $images,
        private readonly Registry $registry
    ) {
    }

    /**
     * The thumbnails of the order items the new document lists: order item id => URL, without items that have none.
     *
     * @param string $type invoice, shipment or creditmemo.
     * @param int[] $orderItemIds
     * @return array<int, string>
     */
    public function forDocument(string $type, array $orderItemIds): array
    {
        $entity = $this->registry->registry(self::DOCUMENTS[$type] ?? '');
        $order = is_object($entity) && method_exists($entity, 'getOrder') ? $entity->getOrder() : null;
        if (!$order instanceof Order) {
            return [];
        }
        $urls = [];
        foreach (array_unique(array_map('intval', $orderItemIds)) as $id) {
            $item = $order->getItemById($id);
            $url = $item instanceof Order\Item ? $this->url($item) : '';
            if ($url !== '') {
                $urls[$id] = $url;
            }
        }

        return $urls;
    }

    /**
     * An order item's product thumbnail, or '' when the product is gone or has no image.
     */
    public function url(Order\Item $item): string
    {
        try {
            $product = $item->getProduct();
            $file = $product?->getData('thumbnail') ?: $product?->getData('small_image');
            if (!$product || !$file || $file === 'no_selection') {
                return '';
            }

            return $this->images->init($product, 'product_listing_thumbnail')
                ->setImageFile($file)->resize(88, 88)->getUrl();
        } catch (\Throwable) {
            return '';
        }
    }
}
