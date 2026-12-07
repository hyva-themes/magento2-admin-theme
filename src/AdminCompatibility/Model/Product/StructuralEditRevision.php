<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Catalog\Model\Product;

class StructuralEditRevision
{
    public function fingerprint(Product $product, array $source, array $preserved, array $fixedTaxCodes): string
    {
        $record = $source['product'];
        $related = [];
        foreach ((array) ($source['links'] ?? []) as $type => $links) {
            $related[$type] = is_array($links) ? $this->columns($links, ['id', 'sku', 'position', 'qty']) : $links;
        }
        // PreservedData already resolves store inheritance, inventory mode and assigned websites.
        $assignments = array_filter($preserved, static fn (string $name): bool => (bool) preg_match(
            '/^product\[(category_ids|website_ids|stock_data|quantity_and_stock_status)\]/',
            $name
        ), ARRAY_FILTER_USE_KEY);
        $media = array_keys($product->getMediaAttributes());
        $values = [
            'set' => $product->getOrigData('attribute_set_id'),
            'type' => $product->getOrigData('type_id'),
            'assignments' => $assignments,
            'product' => array_intersect_key($record, array_flip([
                'stock_data', 'quantity_and_stock_status', 'options', 'tier_price', 'configurable_attributes_data',
                'media_gallery', ...$media, ...$fixedTaxCodes,
            ])),
            'media_inheritance' => array_intersect_key($source['use_default'] ?? [], array_flip($media)),
            'links' => $related,
            'sources' => $source['sources']['assigned_sources'] ?? [],
            'variations' => $this->columns($source['configurable-matrix'] ?? [], [
                'id', 'sku', 'qty', 'price', 'status', 'configurable_attribute', 'quantity_per_source',
            ]),
            'bundle' => $source['bundle_options'] ?? [],
            'downloadable' => $source['downloadable'] ?? [],
        ];
        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }

    private function columns(array $rows, array $columns): array
    {
        $keys = array_flip($columns);
        return array_map(
            static fn (mixed $row): mixed => is_array($row) ? array_intersect_key($row, $keys) : $row,
            $rows
        );
    }
}
