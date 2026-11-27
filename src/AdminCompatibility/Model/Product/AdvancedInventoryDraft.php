<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Hyva\AdminCompatibility\Ui\PickerConfig;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Type;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\CatalogInventory\Model\Stock\Item;
use Magento\Framework\Serialize\Serializer\Serialize;
use Magento\InventoryCatalogApi\Model\IsSingleSourceModeInterface;

class AdvancedInventoryDraft
{
    public const MARKER = 'hyva_admin_advanced_inventory_draft';
    public const RETRY = 'hyva_admin_advanced_inventory_retry';
    private const SECTION = 'advanced_inventory_modal';

    public function __construct(
        private readonly ScopedSaveToken $tokens,
        private readonly StockRegistryInterface $stock,
        private readonly IsSingleSourceModeInterface $inventoryMode,
        private readonly Serialize $serializer
    ) {
    }

    public function issue(Product $product, array $form): ?string
    {
        if ($this->sectionIndex($form) === null || ($purpose = $this->purpose($product)) === null) {
            return null;
        }
        return $this->tokens->issue($product, $purpose);
    }

    public function matches(Product $product, mixed $token): bool
    {
        return is_string($token) && ($purpose = $this->purpose($product)) !== null
            && $this->tokens->matches($product, $purpose, $token);
    }

    public function restore(Product $product, array &$form, array &$posted, array &$expected): bool
    {
        $token = $posted[self::MARKER] ?? null;
        $retry = $posted[self::RETRY] ?? null;
        if ($token === null && $retry === null) {
            return true;
        }
        $index = $this->sectionIndex($form);
        if ($index === null || !$this->matches($product, $token)
            || ($retry !== null && (!is_string($retry) || !$this->tokens->sameSignature($retry, $token)))
        ) {
            return false;
        }

        $group = &$form['groups'][$index];
        $aliases = [];
        $changed = false;
        foreach ($group['fields'] as &$field) {
            [, $key] = explode('.', $field['scope'], 2);
            $control = &$group['data']['fields'][$key];
            if ($control['disabled']) {
                continue;
            }
            $initial = is_bool($field['value']) ? (string) (int) $field['value'] : (string) $field['value'];
            $control['initial'] = $initial;
            $name = $control['name'];
            $value = $posted[$name] ?? null;
            $inherit = $control['inherit'];
            $toggled = false;
            if ($inherit) {
                $flag = $posted[$inherit['name']] ?? null;
                if ($flag !== null && !in_array($flag, ['0', '1'], true)) {
                    return false;
                }
                $control['inherited'] = $inherit['checked'];
                if ($flag !== null) {
                    $checked = $flag === '1';
                    $toggled = $checked !== $inherit['checked'];
                    $changed = $changed || $toggled;
                    $field['inherit']['checked'] = $checked;
                    $expected[$inherit['name']] = $flag;
                    if ($toggled && $checked && $inherit['configured'] !== null && $value !== $inherit['configured']) {
                        return false;
                    }
                }
            }
            if ($value === null || (!$toggled && $value === (string) ($expected[$name] ?? $initial))) {
                continue;
            }
            if (!is_string($value) || !$this->canDisplay($field, $value)) {
                return false;
            }
            $expected[$name] = $value;
            $field['value'] = $value;
            $changed = true;
            if ($control['alias']) {
                $aliases[$name] = $value;
            }
        }
        unset($field, $control, $group);

        foreach ($form['groups'] as &$group) {
            foreach ($group['fields'] as &$field) {
                if (!$field['disabled'] && isset($aliases[$field['name']])) {
                    $field['value'] = $aliases[$field['name']];
                }
            }
            unset($field);
        }
        unset($group);

        unset($posted[self::MARKER], $posted[self::RETRY]);
        if ($changed) {
            $form['hidden'][self::RETRY] = $token;
        }
        return true;
    }

    private function sectionIndex(array $form): ?int
    {
        $ids = array_column($form['groups'], 'id');
        $index = array_search(self::SECTION, $ids, true);
        return $form['scoped'] || $index === false || in_array('sources', $ids, true)
            || ($form['groups'][$index]['template'] ?? null) !== 'Hyva_AdminCompatibility::product/stock-inventory.phtml'
            ? null : $index;
    }

    private function purpose(Product $product): ?string
    {
        if (!$product->getId() || (int) $product->getStoreId() || $product->isReadonly() || $product->getInventoryReadonly()
            || !in_array($product->getTypeId(), [Type::TYPE_SIMPLE, Type::TYPE_VIRTUAL], true)
            || $product->getTypeId() !== $product->getOrigData('type_id')
            || (int) $product->getAttributeSetId() !== (int) $product->getOrigData('attribute_set_id')
            || !$this->inventoryMode->execute()
        ) {
            return null;
        }
        $item = $this->stock->getStockItem((int) $product->getId(), 0);
        if (!$item instanceof Item || !$item->getItemId() || (int) $item->getProductId() !== (int) $product->getId()) {
            return null;
        }
        $values = $item->getOrigData();
        if (!is_array($values) || !$values || array_filter($values, static fn ($value): bool => $value !== null && !is_scalar($value))) {
            return null;
        }
        ksort($values);
        return self::MARKER . ':' . $product->getTypeId() . ':' . hash('sha256', $this->serializer->serialize($values));
    }

    private function canDisplay(array $field, string $value): bool
    {
        if ($field['type'] === 'checkbox') {
            return in_array($value, array_map('strval', $field['valueMap']), true);
        }
        if ($field['type'] === 'select') {
            foreach (PickerConfig::optionGroups($field['options']) as $options) {
                foreach ($options as $option) {
                    if (empty($option['disabled']) && (string) ($option['value'] ?? '') === $value) {
                        return true;
                    }
                }
            }
            return false;
        }
        return $field['type'] === 'input' && ($value === '' || (is_numeric($value) && is_finite((float) $value)));
    }
}
