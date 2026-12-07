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
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponentFactory;

class ConfigurableGenerationChoices
{
    public function __construct(
        private readonly UiComponentFactory $components,
        private readonly AttributesListInterface $attributes,
        private readonly AuthorizationInterface $authorization
    ) {
    }

    public function forAttributeSet(int $attributeSet): array
    {
        $provider = $this->components->create('product_attributes_listing')->getContext()->getDataProvider();
        $resource = $provider?->getConfigData()['aclResource'] ?? '';
        if (!$provider instanceof Attributes || ($resource && !$this->authorization->isAllowed($resource))) {
            return [];
        }
        $provider->getCollection()->setAttributeSetFilter($attributeSet);
        $ids = array_column($provider->getData()['items'], 'attribute_id');
        if (!$ids) {
            return [];
        }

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
