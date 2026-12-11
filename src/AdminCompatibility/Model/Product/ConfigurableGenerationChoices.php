<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\ConfigurableProduct\Model\AttributesListInterface;
use Magento\ConfigurableProduct\Ui\DataProvider\Attributes;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponentFactory;

class ConfigurableGenerationChoices
{
    public function __construct(
        private readonly UiComponentFactory $components,
        private readonly AttributesListInterface $attributes,
        private readonly AuthorizationInterface $authorization,
        private readonly ResourceConnection $resources
    ) {
    }

    public function forAttributeSet(int $attributeSet): array
    {
        $ids = $this->listed($attributeSet);
        return $ids ? $this->choices($ids) : [];
    }

    /**
     * Every attribute Magento's wizard offers (its attribute grid is not limited to the product's attribute set), each
     * with `inSet`: those in the set first. Magento adds the others to a set on save (the attribute set chooser).
     */
    public function eligible(int $attributeSet): array
    {
        $all = $this->listed(null);
        if (!$all) {
            return [];
        }
        $connection = $this->resources->getConnection();
        $inSet = array_fill_keys(array_map('intval', $connection->fetchCol($connection->select()
            ->from($this->resources->getTableName('eav_entity_attribute'), 'attribute_id')
            ->where('attribute_set_id = ?', $attributeSet))), true);
        $choices = array_map(
            static fn (array $choice): array => $choice + ['inSet' => isset($inSet[$choice['id']])],
            $this->choices($all)
        );
        usort($choices, static fn (array $a, array $b): int => $b['inSet'] <=> $a['inSet']);
        return $choices;
    }

    private function listed(?int $attributeSet): array
    {
        $provider = $this->components->create('product_attributes_listing')->getContext()->getDataProvider();
        $resource = $provider?->getConfigData()['aclResource'] ?? '';
        if (!$provider instanceof Attributes || ($resource && !$this->authorization->isAllowed($resource))) {
            return [];
        }
        if ($attributeSet !== null) {
            $provider->getCollection()->setAttributeSetFilter($attributeSet);
        }
        return array_column($provider->getData()['items'], 'attribute_id');
    }

    private function choices(array $ids): array
    {
        $eligible = array_fill_keys($ids, true);
        $choices = [];
        foreach ($this->attributes->getAttributes($ids) as $attribute) {
            if (!isset($eligible[$attribute['id'] ?? 0]) || !is_string($attribute['code'] ?? null)
                || !preg_match('/\A[a-z][a-z0-9_]*\z/i', $attribute['code'])
            ) {
                continue;
            }
            $options = [];
            foreach ($attribute['options'] as $option) {
                $value = $option['value'] ?? '';
                if (!is_scalar($value) || !ctype_digit((string) $value) || !(int) $value
                    || !isset($option['label']) || trim((string) $option['label']) === ''
                ) {
                    continue;
                }
                $options[] = ['value' => (string) $value, 'label' => (string) $option['label']];
            }
            if ($options) {
                $choices[] = [
                    'id' => (int) $attribute['id'], 'code' => $attribute['code'],
                    'label' => (string) $attribute['label'], 'options' => $options,
                    // Magento_Swatches lists this for attributes that are not swatches; without it the wizard offers none.
                    'canCreate' => !empty($attribute['canCreateOption']),
                ];
            }
        }
        usort($choices, static fn (array $a, array $b): int => strcasecmp($a['label'], $b['label']) ?: strcmp($a['code'], $b['code']));

        return $choices;
    }
}
