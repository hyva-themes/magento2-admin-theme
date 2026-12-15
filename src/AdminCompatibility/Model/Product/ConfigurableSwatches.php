<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The visual swatches (a colour or a small image) of configurable option values, so the variants table can show
 * the swatch beside a value. Reads Magento's swatch table directly: no dependency on Magento_Swatches, and a value
 * without a visual swatch (text swatches, attributes without swatches, the module removed) simply has none.
 */
class ConfigurableSwatches
{
    private const TABLE = 'eav_attribute_option_swatch';
    private const TYPE_COLOR = 1;
    private const TYPE_IMAGE = 2;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @param list<int> $optionIds
     * @return array<string, array{color: string}|array{image: string}> by option ID
     */
    public function forOptions(array $optionIds, int $storeId = 0): array
    {
        $optionIds = array_values(array_unique(array_filter(array_map('intval', $optionIds), static fn (int $id): bool => $id > 0)));
        if (!$optionIds) {
            return [];
        }
        try {
            $connection = $this->resource->getConnection();
            $table = $this->resource->getTableName(self::TABLE);
            if (!$connection->isTableExists($table)) {
                return [];
            }
            $rows = $connection->fetchAll(
                $connection->select()->from($table, ['option_id', 'store_id', 'type', 'value'])
                    ->where('option_id IN (?)', $optionIds)
                    ->where('store_id IN (?)', array_unique([0, $storeId]))
                    ->order('store_id ASC')
            );
            $media = rtrim($this->storeManager->getStore($storeId)->getBaseUrl(UrlInterface::URL_TYPE_MEDIA), '/');
        } catch (\Exception) {
            return [];
        }

        $swatches = [];
        foreach ($rows as $row) {
            $value = trim((string) $row['value']);
            $swatch = match ((int) $row['type']) {
                self::TYPE_COLOR => (preg_match('/\A#[0-9a-f]{3,8}\z/i', $value) ? ['color' => $value] : null),
                self::TYPE_IMAGE => (preg_match('#\A(/[a-z0-9_-][a-z0-9_.-]*)+\z#i', $value) && !str_contains($value, '..')
                    ? ['image' => $media . '/attribute/swatch' . $value] : null),
                default => null,
            };
            // A store view's own swatch (read last) replaces the default one; an unusable one keeps the default.
            if ($swatch !== null) {
                $swatches[(string) $row['option_id']] = $swatch;
            }
        }
        return $swatches;
    }
}
