<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Hyva\AdminCompatibility\Model\Inventory\InventorySources;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\InventoryApi\Api\SourceItemRepositoryInterface;

class ConfigurableExpansion
{
    // Above this many linked variations, Edit configurations stays with Magento's own wizard.
    public const EDIT_LIMIT = 1000;

    public function __construct(
        private readonly CollectionFactory $products,
        private readonly InventorySources $inventory,
        private readonly SearchCriteriaBuilder $criteria
    ) {
    }

    /**
     * The choices for editing the configurations of a saved product, as Magento's wizard edits them: every option of
     * the attribute set can be added or removed and every value chosen or un-chosen.
     *
     * The options in use come first, in their saved order, with their values marked 'current'; the other options
     * follow in the order of the choices. Null when the saved variations do not match their options (Magento's own
     * wizard handles those).
     */
    public function edit(Product $parent, array $choices): ?array
    {
        $prepared = $this->prepare($parent, $choices, self::EDIT_LIMIT);
        if ($prepared === null) {
            return null;
        }
        $labels = array_column($choices, 'label', 'id');
        $current = [];
        foreach ($prepared['attributes'] as $attribute) {
            foreach ($attribute['options'] as &$option) {
                $option['current'] = $option['locked'];
                unset($option['locked']);
            }
            unset($option);
            // Magento's wizard posts the attribute's own label, as its attribute grid shows it.
            $attribute['label'] = (string) ($labels[$attribute['id']] ?? $attribute['label']);
            $current[$attribute['id']] = $attribute;
        }
        $others = array_values(array_filter($choices, static fn (array $choice): bool => !isset($current[$choice['id']])));

        return [
            'attributes' => [...array_values($current), ...$others],
            'current' => array_keys($current),
            'retained' => $prepared['retained'],
        ];
    }

    public function prepare(Product $parent, array $choices, int $limit = Configurations::VARIANT_LIMIT): ?array
    {
        $type = $parent->getTypeInstance();
        if (!$type instanceof Configurable || !$parent->getId()) {
            return null;
        }
        $ids = array_map('intval', array_merge(...array_values($type->getChildrenIds((int) $parent->getId(), false))));
        sort($ids, SORT_NUMERIC);
        if (!$ids || count($ids) >= $limit || count(array_unique($ids)) !== count($ids)) {
            return null;
        }

        $choices = array_column($choices, null, 'id');
        $attributes = $fields = [];
        foreach ($type->getConfigurableAttributesAsArray($parent) as $id => $stored) {
            $choice = $choices[$id] ?? null;
            $values = array_map('strval', array_column($stored['values'], 'value_index'));
            if (!$choice || $stored['attribute_code'] !== $choice['code'] || !$values || !$stored['id']
                || array_diff($values, array_column($choice['options'], 'value'))
                || (int) $stored['position'] !== count($attributes)
            ) {
                return null;
            }
            $choice['label'] = (string) $stored['label'];
            foreach ($choice['options'] as &$option) {
                $option['locked'] = in_array($option['value'], $values, true);
            }
            unset($option);
            $attributes[] = $choice;
            $fields[$id] = ['id' => (string) $stored['id'], 'use_default' => (string) $stored['use_default']];
        }
        if (!$attributes) {
            return null;
        }

        $children = $this->products->create()->addIdFilter($ids)
            ->addAttributeToSelect(array_column($attributes, 'code'))->getItems();
        $retained = $keys = [];
        foreach ($ids as $id) {
            $child = $children[$id] ?? null;
            if (!$child || (int) $child->getAttributeSetId() !== (int) $parent->getAttributeSetId()) {
                return null;
            }
            $values = [];
            foreach ($attributes as $attribute) {
                $value = (string) $child->getData($attribute['code']);
                $options = array_column($attribute['options'], null, 'value');
                if (empty($options[$value]['locked'])) {
                    return null;
                }
                $values[] = $value;
            }
            sort($values, SORT_STRING);
            $key = implode('-', $values);
            if (isset($keys[$key])) {
                return null;
            }
            $keys[$key] = true;
            $retained[] = ['id' => $id, 'key' => $key, 'sku' => (string) $child->getSku()];
        }

        return ['attributes' => $attributes, 'fields' => $fields, 'retained' => $retained, 'sku' => (string) $parent->getSku()];
    }

    public function skusAvailable(array $skus): bool
    {
        if ($this->products->create()->addAttributeToFilter('sku', ['in' => $skus])->getSize()) {
            return false;
        }
        if (!$this->inventory->has(SourceItemRepositoryInterface::class)) {
            // Without MSI there are no source items to collide with.
            return true;
        }
        $criteria = $this->criteria->addFilter('sku', $skus, 'in')->setPageSize(1)->create();
        return !$this->inventory->get(SourceItemRepositoryInterface::class)->getList($criteria)->getItems();
    }
}
