<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Type;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\LocalizedException;

/**
 * What the product selector asks of a product collection, whichever endpoint serves it: one search across name and
 * SKU, the type and status filters, and the columns it shows (type, status, visibility, price, quantity).
 */
class SelectorFields
{
    public const REQUEST_PARAM = 'hyva_product_selector';
    public const SEARCH_PARAM = 'hyva_product_search';
    public const TYPE_PARAM = 'hyva_product_type';
    public const STATUS_PARAM = 'hyva_product_status';
    /** Exact SKUs, one per line (Paste SKUs in Manage products); at most MAX_SKUS. */
    public const SKUS_PARAM = 'hyva_product_skus';
    public const MAX_SKUS = 200;
    private const ATTRIBUTES = ['name', 'sku', 'status', 'visibility', 'price', 'thumbnail'];
    private const STOCK_TABLE = 'cataloginventory_stock_item';

    public function __construct(
        private readonly Type $types
    ) {
    }

    /**
     * The selector's query from the request, or null when a value is not one the selector sends.
     *
     * @param RequestInterface $request
     * @return array{search: string, type: ?string, status: ?int, skus: string[]}|null
     */
    public function query(RequestInterface $request): ?array
    {
        $search = $request->getParam(self::SEARCH_PARAM, '');
        $type = $request->getParam(self::TYPE_PARAM, '');
        $status = $request->getParam(self::STATUS_PARAM, '');
        $skus = $request->getParam(self::SKUS_PARAM, '');
        if (!is_string($search) || mb_strlen($search) > 255 || !is_string($type) || !is_string($status)
            || !is_string($skus) || strlen($skus) > self::MAX_SKUS * 65
            || ($type !== '' && !isset($this->typeOptions()[$type]))
            || ($status !== '' && !isset($this->statusOptions()[$status]))
        ) {
            return null;
        }
        $skus = array_values(array_unique(array_filter(array_map('trim', explode("\n", $skus)), 'strlen')));
        if (count($skus) > self::MAX_SKUS) {
            return null;
        }

        return ['search' => trim($search), 'type' => $type === '' ? null : $type,
            'status' => $status === '' ? null : (int) $status, 'skus' => $skus];
    }

    /**
     * Applies the selector's query and columns to a listing's collection.
     *
     * @param Collection $collection
     * @param array{search: string, type: ?string, status: ?int, skus?: string[]} $query
     */
    public function prepare(Collection $collection, array $query): void
    {
        $collection->addAttributeToSelect(self::ATTRIBUTES);
        $this->joinQuantity($collection);
        if ($query['search'] !== '') {
            $like = '%' . strtr($query['search'], ['\\' => '\\\\', '%' => '\%', '_' => '\_']) . '%';
            $collection->addAttributeToFilter([
                ['attribute' => 'name', 'like' => $like],
                ['attribute' => 'sku', 'like' => $like],
            ], null, 'left');
        }
        if (!empty($query['skus'])) {
            $collection->addAttributeToFilter('sku', ['in' => $query['skus']]);
        }
        if ($query['type'] !== null) {
            $collection->addAttributeToFilter('type_id', $query['type']);
        }
        if ($query['status'] !== null) {
            $collection->addAttributeToFilter('status', $query['status']);
        }
    }

    /**
     * Readable labels for the codes in a product row. Composite products have no quantity of their own.
     */
    public function describe(array $row): array
    {
        $type = (string) ($row['type_id'] ?? '');
        $status = (string) ($row['status'] ?? '');
        $visibility = (string) ($row['visibility'] ?? '');
        $row['type_text'] ??= $this->typeOptions()[$type] ?? $type;
        $row['status_text'] ??= $this->statusOptions()[$status] ?? null;
        $row['visibility_text'] ??= $this->visibilityOptions()[$visibility] ?? null;
        if (in_array($type, $this->types->getCompositeTypes(), true)) {
            $row['qty'] = null;
        }

        return $row;
    }

    /** @return array<string, string> */
    public function typeOptions(): array
    {
        return $this->strings($this->types->getOptionArray());
    }

    /** @return array<string, string> */
    public function statusOptions(): array
    {
        return $this->strings(Status::getOptionArray());
    }

    /** @return array<string, string> */
    public function visibilityOptions(): array
    {
        return $this->strings(Visibility::getOptionArray());
    }

    /** @return array<string, string> */
    private function strings(array $options): array
    {
        $strings = [];
        foreach ($options as $value => $label) {
            $strings[(string) $value] = (string) $label;
        }

        return $strings;
    }

    /** Joins the default stock quantity unless the listing already shows it or Magento Inventory is removed. */
    private function joinQuantity(Collection $collection): void
    {
        $connection = $collection->getConnection();
        if (!$connection->isTableExists($collection->getTable(self::STOCK_TABLE))) {
            return;
        }
        try {
            // Manage products shows what is out of stock.
            $collection->joinField(
                'is_in_stock',
                self::STOCK_TABLE,
                'is_in_stock',
                'product_id=entity_id',
                '{{table}}.stock_id=1',
                'left'
            );
        } catch (LocalizedException) {
            // A listing that joins the stock status itself keeps its own.
        }
        try {
            $collection->joinField('qty', self::STOCK_TABLE, 'qty', 'product_id=entity_id', '{{table}}.stock_id=1', 'left');
        } catch (LocalizedException) {
            // Grouped and bundle listings join the quantity themselves.
            return;
        }
    }
}
