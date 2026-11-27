<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\Backend\Tierprice;
use Magento\Framework\EntityManager\MetadataPool;

class ScopedTierPriceEdit
{
    public const PROOF = 'hyva_admin_website_tier_price';
    private const AMOUNTS = ['fixed' => 'price', 'percent' => 'percentage_value'];

    public function __construct(
        private readonly ScopedSaveToken $tokens,
        private readonly Tierprice $resource,
        private readonly MetadataPool $metadata
    ) {
    }

    public function issue(Product $product, array $collection, array $saved): ?string
    {
        $fields = array_column($collection['fields'], null, 'path');
        $policy = [
            'website' => (int) $product->getStore()->getWebsiteId(),
            'groups' => $this->options($fields['cust_group']),
            'types' => $this->options($fields['value_type']),
        ];
        $rows = $this->submitted($collection['rows'], $policy, true);
        if ($rows === null) {
            return null;
        }
        $policy['baseline'] = $this->digest($rows);
        $policy['revision'] = $this->revision($saved);
        return json_encode([
            'policy' => $policy,
            'token' => $this->tokens->issue($product, self::PROOF . ':' . $this->digest($policy)),
        ], JSON_THROW_ON_ERROR);
    }

    public function prepare(Product $product, mixed $proof, mixed $posted, array $saved): ?array
    {
        $policy = $this->policy($product, $proof);
        $rows = $policy ? $this->submitted($posted, $policy) : null;
        if ($rows === null) {
            return null;
        }
        if (hash_equals($policy['baseline'], $this->digest($rows))) {
            return ['changed' => false, 'rows' => $saved];
        }
        if (!hash_equals($policy['revision'], $this->revision($saved))) {
            return ['stale' => true];
        }
        $global = array_filter($saved, static fn (array $row): bool => (int) $row['website_id'] === 0);
        return ['changed' => true, 'rows' => [...$global, ...array_values($rows)], 'revision' => $policy['revision']];
    }

    public function lockMatches(Product $product, string $expected): bool
    {
        $connection = $this->resource->getConnection();
        if ($connection->getTransactionLevel() < 1) {
            return false;
        }
        $select = $this->locked($product, (int) $product->getStore()->getWebsiteId());
        return hash_equals($expected, $this->revision($connection->fetchAll($select)));
    }

    public function protectedRevision(Product $product): string
    {
        $select = $this->locked($product)->where('website_id <> ?', (int) $product->getStore()->getWebsiteId());
        $rows = array_column($this->resource->getConnection()->fetchAll($select), null, 'price_id');
        ksort($rows);
        return $this->digest($rows);
    }

    private function locked(Product $product, ?int $website = null): \Magento\Framework\DB\Select
    {
        $field = $this->metadata->getMetadata(ProductInterface::class)->getLinkField();
        return $this->resource->getSelect($website)->where($field . ' = ?', $product->getData($field))->forUpdate();
    }

    private function policy(Product $product, mixed $proof): ?array
    {
        if (!is_string($proof) || strlen($proof) > 32768) {
            return null;
        }
        $data = json_decode($proof, true, 6);
        $policy = $data['policy'] ?? null;
        $token = $data['token'] ?? null;
        if (!is_array($policy) || !is_string($token)
            || ($policy['website'] ?? null) !== (int) $product->getStore()->getWebsiteId()
            || !$policy['website'] || $product->getResource()->getAttribute(ScopedTierPrices::ATTRIBUTE)->isScopeGlobal()
            || !$this->tokens->matches($product, self::PROOF . ':' . $this->digest($policy), $token)
        ) {
            return null;
        }
        return $policy;
    }

    private function submitted(mixed $posted, array $policy, bool $prepared = false): ?array
    {
        if (!is_array($posted) || !array_is_list($posted)) {
            return null;
        }
        $rows = [];
        foreach ($posted as $row) {
            $type = $row['value_type'] ?? null;
            $group = $row['cust_group'] ?? null;
            $website = $row['website_id'] ?? null;
            $qty = $this->number($row['price_qty'] ?? null, 4);
            if (!is_array($row) || !is_string($type) || !isset(self::AMOUNTS[$type]) || !in_array($type, $policy['types'], true)
                || !$this->id($group) || !in_array((string) $group, $policy['groups'], true)
                || !$this->id($website) || (int) $website !== $policy['website']
                || $qty === null || (float) $qty <= 0 || (float) $qty >= 100000000
                || (!$prepared && count($row) !== 5)
            ) {
                return null;
            }
            $key = self::AMOUNTS[$type];
            $value = $this->number($row[$key] ?? null, $type === 'percent' ? 4 : 6);
            if ($value === null || ($type === 'percent' && ((float) $value <= 0 || (float) $value > 100))
                || (float) $value >= 1e14
            ) {
                return null;
            }
            $rows[] = [
                'website_id' => (string) $website, 'cust_group' => (string) $group,
                'price_qty' => $qty, 'value_type' => $type, $key => $value,
            ];
        }
        usort($rows, static fn (array $a, array $b): int =>
            [$a['cust_group'], $a['price_qty']] <=> [$b['cust_group'], $b['price_qty']]
        );
        return $rows;
    }

    private function options(array $field): array
    {
        return array_map('strval', array_column(array_filter($field['options'], static fn (array $option): bool =>
            empty($option['disabled'])
        ), 'value'));
    }

    private function number(mixed $value, int $scale): ?string
    {
        if ((!is_int($value) && !is_float($value) && !is_string($value)) || !is_numeric($value)
            || !is_finite((float) $value) || (float) $value < 0 || strlen((string) $value) > 32
        ) {
            return null;
        }
        return number_format((float) $value, $scale, '.', '');
    }

    private function id(mixed $value): bool
    {
        return (is_string($value) || is_int($value)) && ctype_digit((string) $value);
    }

    private function revision(array $rows): string
    {
        $snapshot = [];
        foreach ($rows as $row) {
            $snapshot[(int) $row['price_id']] = [
                (int) $row['website_id'], (int) $row['all_groups'], $row['all_groups'] ? 0 : (int) $row['cust_group'],
                (string) $row['price_qty'], (float) $row['percentage_value'] > 0 ? null : (string) $row['price'],
                $row['percentage_value'] === null ? null : (string) $row['percentage_value'],
            ];
        }
        ksort($snapshot);
        return $this->digest($snapshot);
    }

    private function digest(array $value): string
    {
        return hash('sha256', json_encode($value, JSON_THROW_ON_ERROR));
    }
}
