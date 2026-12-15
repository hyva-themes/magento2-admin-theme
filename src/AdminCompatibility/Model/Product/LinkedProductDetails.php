<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\Store;

/**
 * What a linked product's row shows besides Magento's own columns: a link to the product, whether it is enabled and in
 * stock (default scope, default stock), and its price as a number. Only read, never posted: the row's posted keys are
 * decided by the collection (CollectionTranslator::rowData()).
 */
class LinkedProductDetails
{
    private const STOCK_TABLE = 'cataloginventory_stock_item';

    /**
     * @param CollectionFactory $products
     * @param UrlInterface $urls
     */
    public function __construct(
        private readonly CollectionFactory $products,
        private readonly UrlInterface $urls
    ) {
    }

    /**
     * Adds `url`, `enabled`, `inStock` (null when unknown) and `priceValue` (null when unknown) to each row.
     *
     * @param array<int|string, mixed> $rows
     * @param string $key the row key that holds the product id
     * @return array<int, mixed>
     */
    public function apply(array $rows, string $key = 'id'): array
    {
        $ids = [];
        foreach ($rows as $row) {
            $id = is_array($row) ? ($row[$key] ?? null) : null;
            if ((is_int($id) || is_string($id)) && preg_match('/\A[1-9][0-9]{0,9}\z/', (string) $id)) {
                $ids[(int) $id] = true;
            }
        }
        if (!$ids) {
            return $rows;
        }
        $details = $this->details(array_keys($ids));
        foreach ($rows as &$row) {
            if (is_array($row) && isset($details[(int) ($row[$key] ?? 0)])) {
                $row += $details[(int) $row[$key]];
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * Reads the details of the products in one query.
     *
     * @param int[] $ids
     * @return array<int, array{url: string, enabled: bool, inStock: ?bool, priceValue: ?float}>
     */
    private function details(array $ids): array
    {
        $collection = $this->products->create()->setStoreId(Store::DEFAULT_STORE_ID);
        $collection->addIdFilter($ids)->addAttributeToSelect(['status', 'price']);
        $stock = $collection->getConnection()->isTableExists($collection->getTable(self::STOCK_TABLE));
        if ($stock) {
            try {
                $collection->joinField(
                    'hyva_in_stock',
                    self::STOCK_TABLE,
                    'is_in_stock',
                    'product_id=entity_id',
                    '{{table}}.stock_id=1',
                    'left'
                );
            } catch (LocalizedException) {
                $stock = false;
            }
        }
        $details = [];
        foreach ($collection as $product) {
            $inStock = $product->getData('hyva_in_stock');
            $price = $product->getData('price');
            $details[(int) $product->getId()] = [
                'url' => $this->urls->getUrl('catalog/product/edit', ['id' => $product->getId()]),
                'enabled' => (int) $product->getData('status') === Status::STATUS_ENABLED,
                'inStock' => $stock && $inStock !== null ? (bool) (int) $inStock : null,
                'priceValue' => is_numeric($price) ? (float) $price : null,
            ];
        }

        return $details;
    }
}
