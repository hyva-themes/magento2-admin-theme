<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Catalog\Api\Data\ProductAttributeInterface;
use Magento\CustomerImportExport\Model\Export\Address;
use Magento\CustomerImportExport\Model\Export\Customer;
use Magento\Eav\Model\Entity\Attribute;
use Magento\Framework\Data\Collection;
use Magento\Framework\Data\Form;
use Magento\Framework\Data\Form\Element\Select;
use Magento\Framework\Phrase;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\ImportExport\Block\Adminhtml\Export\Filter;
use Magento\ImportExport\Model\Export;
use Magento\ImportExport\Model\Export\ConfigInterface;

class ExportFields
{
    public function __construct(
        private readonly LegacyFields $fields,
        private readonly ConfigInterface $configuration,
        private readonly TimezoneInterface $timezone
    ) {
    }

    public function settings(Form $form): ?array
    {
        $entity = $form->getElement('entity');
        if (!$entity instanceof Select || $entity->getOnchange() !== 'varienExport.getFilter();') {
            return null;
        }
        $entity->unsetData('onchange')->setRequired(true);

        return $this->fields->translate($form);
    }

    public function attributes(Filter $filter, string $entity): ?array
    {
        $model = $this->configuration->getEntities()[$entity]['model'] ?? null;
        $dateFormat = in_array($model, [Customer::class, Address::class], true) ? $this->timezone->getDateFormat() : null;
        $canExclude = $entity !== 'catalog_product';
        $attributes = [];
        $collection = $filter->getCollection();
        if (!$collection instanceof Collection) {
            return null;
        }
        foreach ($collection->setOrder('attribute_code', Collection::SORT_ORDER_ASC)->getItems() as $attribute) {
            if (!$attribute instanceof Attribute) {
                return null;
            }
            $code = $attribute->getAttributeCode();
            $label = $attribute->getFrontendLabel() ?: $code;
            if (!is_string($code) || !preg_match('/\A[a-zA-Z0-9_]+\z/', $code) || isset($attributes[$code])
                || (!is_string($label) && !$label instanceof Phrase)
            ) {
                return null;
            }
            $type = $code === 'updated_at' ? Export::FILTER_TYPE_DATE : Export::getAttributeFilterType($attribute);
            if ($type === Export::FILTER_TYPE_DATE && $dateFormat !== null && !$this->supportsDateFormat($dateFormat)) {
                return null;
            }
            $name = $filter->getFilterElementName($code);
            if ($name !== Export::FILTER_ELEMENT_GROUP . '[' . $code . ']') {
                return null;
            }
            $options = match ($type) {
                Export::FILTER_TYPE_SELECT, Export::FILTER_TYPE_MULTISELECT => $this->options($attribute, $type),
                Export::FILTER_TYPE_INPUT, Export::FILTER_TYPE_DATE, Export::FILTER_TYPE_NUMBER => [],
                default => null,
            };
            $exclude = $canExclude ? $attribute->getAttributeId() : null;
            if ($options === null || ($exclude !== null && !is_int($exclude) && !is_string($exclude))) {
                return null;
            }
            $attributes[$code] = [
                'code' => $code,
                'label' => (string) $label,
                'name' => $name,
                'type' => $type,
                'dateFormat' => $type === Export::FILTER_TYPE_DATE ? $dateFormat : null,
                'options' => $options,
                'exclude' => $exclude,
                'from' => $code === ProductAttributeInterface::CODE_TIER_PRICE ? __('Fixed Price: From') : __('From'),
            ];
        }
        return $attributes ?: null;
    }

    private function supportsDateFormat(string $format): bool
    {
        return (bool) preg_match('/\A(?:d{1,2}|M{1,2}|yyyy|yy?|[^\p{L}\p{N}])+\z/u', $format)
            && preg_match_all('/[yMd]+/', $format, $parts) === 3
            && count(array_unique(array_map(static fn (string $part): string => $part[0], $parts[0]))) === 3;
    }

    private function options(Attribute $attribute, string $type): ?array
    {
        $options = $attribute->getFilterOptions();
        if (!$options) {
            $options = $attribute->getSource()->getAllOptions($type === Export::FILTER_TYPE_MULTISELECT);
        } elseif ($type === Export::FILTER_TYPE_SELECT) {
            $options = array_map(
                static fn ($value, $label): array => ['value' => $value, 'label' => $label],
                array_keys($options),
                $options
            );
        }
        if (is_array($options)) {
            $directoryMetadata = array_fill_keys([
                'title', 'country_id', 'is_default', 'is_region_required', 'is_region_visible', 'is_zipcode_optional',
            ], true);
            foreach ($options as &$option) {
                if (is_array($option)) {
                    $option = array_diff_key($option, $directoryMetadata);
                }
            }
            unset($option);
        }
        $prepared = $this->fields->options($options);
        if ($prepared === null) {
            return null;
        }

        return array_values(array_filter($prepared, static fn (array $option): bool => $option['value'] !== ''));
    }
}
