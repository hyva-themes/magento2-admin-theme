<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Type;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\InventoryCatalogApi\Model\IsSingleSourceModeInterface;

class ConfigurableVariantValues
{
    public const PROOF = 'hyva_admin_configurable_values';
    public const FIELDS = ['price', 'qty'];

    public function __construct(
        private readonly ScopedSaveToken $tokens,
        private readonly IsSingleSourceModeInterface $inventoryMode,
        private readonly ProductRepositoryInterface $products,
        private readonly StockRegistryInterface $stock
    ) {
    }

    public function prepare(Product $product, array $rows, array $fields): array
    {
        if (!$this->supports($product) || $fields !== $this->fields()) {
            return [];
        }
        $children = array_map('intval', array_column($rows, 'id'));
        sort($children, SORT_NUMERIC);
        $children = $this->childrenDigest($children);
        $prepared = [];
        foreach ($rows as $row) {
            $values = array_intersect_key($row, array_fill_keys($fields, true));
            if (count($values) !== count($fields) || array_filter($values, fn ($value): bool => !$this->isAmount($value))) {
                continue;
            }
            $id = (int) $row['id'];
            $prepared[$id] = array_map('strval', $values) + [
                'currency' => (string) ($row['price_currency'] ?? ''),
                'proof' => $this->tokens->issue($product, $this->purpose($id, $row['sku'], $values, $children)),
            ];
        }
        return $prepared;
    }

    public function matches(Product $parent, array $post): bool
    {
        $type = $parent->getTypeInstance();
        $proofs = $this->decodeProofs($post[self::PROOF] ?? null);
        $matrix = is_string($post[Configurations::MATRIX] ?? null) ? json_decode($post[Configurations::MATRIX], true) : null;
        $selected = is_string($post[Configurations::ASSOCIATED] ?? null)
            ? json_decode($post[Configurations::ASSOCIATED], true) : null;
        if (!$type instanceof Configurable || !$this->supports($parent) || !$proofs
            || !is_array($matrix) || !array_is_list($matrix) || !is_array($selected) || !array_is_list($selected)
        ) {
            return false;
        }
        $children = array_map('intval', array_merge(...array_values($type->getChildrenIds((int) $parent->getId(), false))));
        sort($children, SORT_NUMERIC);
        $known = array_flip($children);
        $selected = array_flip(array_filter($selected, 'is_int'));
        $children = $this->childrenDigest($children);
        $fields = $this->fields();
        $changes = [];
        foreach ($matrix as $row) {
            $id = is_array($row) ? ($row['id'] ?? null) : null;
            if ((!is_int($id) && !(is_string($id) && ctype_digit($id))) || !isset($proofs[(int) $id])) {
                continue;
            }
            if (!is_int($id) || isset($changes[$id]) || !isset($selected[$id]) || !isset($known[$id])
                || !$this->isValueChange($row, $fields)
            ) {
                return false;
            }
            $changes[$id] = true;
        }
        if (array_diff_key($proofs, $changes)) {
            return false;
        }

        foreach ($proofs as $id => $proof) {
            $child = $this->products->getById($id, true, 0, true);
            if (!$child instanceof Product || $child->isReadonly()
                || !in_array($child->getTypeId(), [Type::TYPE_SIMPLE, Type::TYPE_VIRTUAL], true)
            ) {
                return false;
            }
            $values = ['price' => $child->getPrice()];
            if (in_array('qty', $fields, true)) {
                $values['qty'] = $this->stock->getStockItem($id, 0)->getQty();
            }
            if (array_filter($values, fn ($value): bool => !$this->isAmount($value))
                || !$this->tokens->matches($parent, $this->purpose($id, $child->getSku(), $values, $children), $proof)
            ) {
                return false;
            }
        }
        return true;
    }

    public function decodeProofs(mixed $value): ?array
    {
        $proofs = is_string($value) ? json_decode($value, true, 3) : null;
        if (!is_array($proofs) || !$proofs) {
            return null;
        }
        foreach ($proofs as $id => $proof) {
            if (!is_int($id) || $id < 1 || !is_string($proof) || strlen($proof) > 512) {
                return null;
            }
        }
        return $proofs;
    }

    public function isValueChange(array $row, array $fields): bool
    {
        $allowed = array_fill_keys(['id', 'newProduct', 'was_changed', 'status', ...$fields], true);
        $values = array_intersect_key($row, array_fill_keys($fields, true));
        return $values && !array_diff_key($row, $allowed)
            && ($row['newProduct'] ?? null) === 0 && ($row['was_changed'] ?? null) === true
            && (!array_key_exists('status', $row) || in_array($row['status'], [1, 2], true))
            && !array_filter($values, fn ($value): bool => !$this->isAmount($value));
    }

    private function isAmount(mixed $value): bool
    {
        return is_numeric($value) && is_finite((float) $value) && (float) $value >= 0;
    }

    private function supports(Product $product): bool
    {
        return $product->getId() && $product->getTypeId() === Configurable::TYPE_CODE
            && !(int) $product->getStoreId() && !$product->isReadonly();
    }

    private function fields(): array
    {
        return $this->inventoryMode->execute() ? self::FIELDS : ['price'];
    }

    private function childrenDigest(array $children): string
    {
        return hash('sha256', json_encode($children, JSON_THROW_ON_ERROR));
    }

    private function purpose(int $id, string $sku, array $values, string $children): string
    {
        $snapshot = [$id, $sku, $children, (float) $values['price']];
        if (isset($values['qty'])) {
            $snapshot[] = (float) $values['qty'];
        }
        return self::PROOF . ':' . hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
    }
}
