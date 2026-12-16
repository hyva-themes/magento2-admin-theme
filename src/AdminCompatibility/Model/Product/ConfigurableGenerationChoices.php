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
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\UiComponentFactory;

class ConfigurableGenerationChoices
{
    /**
     * @param UiComponentFactory $components
     * @param ObjectManagerInterface $objects
     * @param AuthorizationInterface $authorization
     * @param ResourceConnection $resources
     */
    public function __construct(
        private readonly UiComponentFactory $components,
        private readonly ObjectManagerInterface $objects,
        private readonly AuthorizationInterface $authorization,
        private readonly ResourceConnection $resources
    ) {
    }

    /**
     * List the attributes of the attribute set that can make variants, with their values, scope and creation rights.
     *
     * @param int $attributeSet
     * @return array
     */
    public function forAttributeSet(int $attributeSet): array
    {
        $ids = $this->listed($attributeSet);
        return $ids ? $this->choices($ids) : [];
    }

    /**
     * List every attribute the variant wizard offers, those in the attribute set first.
     *
     * Every attribute Magento's wizard offers (its attribute grid is not limited to the product's attribute set), each
     * with `inSet`: those in the set first. Magento adds the others to a set on save (the attribute set chooser).
     *
     * @param int $attributeSet
     * @return array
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
            // An option without values yet: its values are created in step two, as in Magento's wizard.
            $this->choices($all, true)
        );
        usort($choices, static fn (array $a, array $b): int => $b['inSet'] <=> $a['inSet']);
        return $choices;
    }

    /**
     * List the ids of the attributes Magento's wizard grid shows, optionally of one attribute set; none without access.
     *
     * @param int|null $attributeSet
     * @return array
     */
    private function listed(?int $attributeSet): array
    {
        if (!interface_exists(AttributesListInterface::class)) {
            return [];
        }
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

    /**
     * Build the variant attribute choices, by label, each with its options, scope and whether values can be created.
     *
     * @param array $ids
     * @param bool $withoutValues
     * @return array
     */
    private function choices(array $ids, bool $withoutValues = false): array
    {
        $eligible = array_fill_keys($ids, true);
        // Its scope, as the design's step one says it: one value for all store views, per website or per store view.
        $connection = $this->resources->getConnection();
        $meta = $connection->fetchAssoc($connection->select()
            ->from(
                $this->resources->getTableName('catalog_eav_attribute'),
                ['attribute_id', 'is_global', 'additional_data']
            )
            ->where('attribute_id IN (?)', array_map('intval', $ids)));
        $choices = [];
        foreach ($this->objects->get(AttributesListInterface::class)->getAttributes($ids) as $attribute) {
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
            // Magento's wizard offers "Create New Value" for attributes that are not swatches (Magento_Swatches' list,
            // which only its wizard controller is given); the same test when the list does not say.
            $canCreate = (bool) ($attribute['canCreateOption'] ?? !$this->isSwatch($meta[$attribute['id']] ?? []));
            if ($options || ($withoutValues && $canCreate)) {
                $choices[] = [
                    'id' => (int) $attribute['id'], 'code' => $attribute['code'],
                    'label' => (string) $attribute['label'], 'options' => $options,
                    'canCreate' => $canCreate,
                    'scope' => match ((int) ($meta[$attribute['id']]['is_global'] ?? 1)) {
                        0 => 'store', 2 => 'website', default => 'global',
                    },
                ];
            }
        }
        usort(
            $choices,
            static fn (array $a, array $b): int => strcasecmp($a['label'], $b['label'])
                ?: strcmp($a['code'], $b['code'])
        );

        return $choices;
    }

    /**
     * Magento_Swatches' test: a visual or text swatch, from the attribute's additional data.
     *
     * @param array $meta
     * @return bool
     */
    private function isSwatch(array $meta): bool
    {
        $data = json_decode((string) ($meta['additional_data'] ?? ''), true);
        return in_array(is_array($data) ? ($data['swatch_input_type'] ?? null) : null, ['visual', 'text'], true);
    }
}
