<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\InventoryApi\Api\SourceItemRepositoryInterface;

class ConfigurableExpansion
{
    public function __construct(
        private readonly CollectionFactory $products,
        private readonly SourceItemRepositoryInterface $sourceItems,
        private readonly SearchCriteriaBuilder $criteria
    ) {
    }

    public function prepare(Product $parent, array $choices): ?array
    {
        $type = $parent->getTypeInstance();
        if (!$type instanceof Configurable || !$parent->getId()) {
            return null;
        }
        $ids = array_map('intval', array_merge(...array_values($type->getChildrenIds((int) $parent->getId(), false))));
        sort($ids, SORT_NUMERIC);
        if (!$ids || count($ids) >= Configurations::VARIANT_LIMIT || count(array_unique($ids)) !== count($ids)) {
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
        $criteria = $this->criteria->addFilter('sku', $skus, 'in')->setPageSize(1)->create();
        return !$this->sourceItems->getList($criteria)->getItems();
    }
}
