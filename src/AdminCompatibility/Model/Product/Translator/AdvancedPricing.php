<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product\Translator;

use Hyva\AdminCompatibility\Model\Product\CollectionTranslator;
use Hyva\AdminCompatibility\Model\Product\ScopedComposite;
use Hyva\AdminCompatibility\Model\Product\SectionTranslatorInterface;
use Magento\Catalog\Model\Product;
use Magento\Customer\Api\Data\GroupInterface;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Store\Model\Store;

class AdvancedPricing implements SectionTranslatorInterface
{
    public const SECTION = 'advanced_pricing_modal';
    private const PREFIX = 'product[tier_price]';
    private const AMOUNT_FIELDS = ['fixed' => 'price', 'percent' => 'percentage_value'];

    /**
     * Takes the translator that turns the tier price rows into a native collection editor.
     *
     * @param CollectionTranslator $collections
     */
    public function __construct(private readonly CollectionTranslator $collections)
    {
    }

    /**
     * The Advanced Pricing section as a native tier price table, or null when Magento's form has changed shape.
     *
     * On a store view the rows are read only, with the rows of the website being edited in their own editor.
     *
     * @param UiComponentInterface|null $section
     * @param array $source The product form's data.
     * @param Product $product
     * @param int|null $editWebsite The website whose rows a store view scope may edit.
     * @return array|null
     */
    public function translate(
        ?UiComponentInterface $section,
        array $source,
        Product $product,
        ?int $editWebsite = null
    ): ?array {
        $pricing = $section?->getComponent('advanced-pricing');
        if ($pricing === null) {
            return null;
        }
        $label = (string) ($section->getData('config')['options']['title'] ?? __('Advanced Pricing'));
        $rows = $source['product']['tier_price'] ?? [];
        $tiers = $pricing->getComponent('tier_price');
        if ($tiers === null || !($tiers->getData('config')['visible'] ?? true)) {
            return $rows ? null : ['label' => $label];
        }
        $config = $tiers->getData('config');
        $record = $tiers->getComponent('record');
        $website = $record?->getComponent('website_id');
        $priceValue = $record?->getComponent('price_value');
        if (!is_array($rows) || $website === null || $priceValue === null
            || ($config['componentType'] ?? '') !== 'dynamicRows'
            || ($config['component'] ?? '') !== 'Magento_Catalog/js/components/dynamic-rows-tier-price'
        ) {
            return null;
        }
        $collection = $this->collections->collection($tiers, [], self::PREFIX);
        $fields = array_column($collection['fields'], null, 'path');
        $types = array_column($fields['value_type']['options'] ?? [], 'value');
        $websiteField = $this->collections->control($website, true);
        $websiteConfig = (array) $website->getData('config');
        if (!$types || array_diff($types, array_keys(self::AMOUNT_FIELDS))
            || !isset($fields['cust_group'], $fields['price_qty']) || $websiteField === null
            || !in_array((string) $websiteField['default'], $this->optionValues($websiteField), true)
        ) {
            return null;
        }
        if (!($website->getData('config')['visible'] ?? true)) {
            unset($fields['website_id']);
        }
        foreach (self::AMOUNT_FIELDS as $type => $name) {
            unset($fields[$name]);
            if (!in_array($type, $types, true)) {
                continue;
            }
            $node = $priceValue->getComponent($name);
            $field = $node === null ? null : $this->collections->control($node, true);
            if ($field === null) {
                return null;
            }
            $field['label'] = (string) ($type === 'percent' ? __('Discount') : __('Price'));
            $field['numeric'] = $field['required'] = true;
            $field['showWhen'] = ['path' => 'value_type', 'values' => [$type]];
            if ($type === 'percent') {
                $field['minimum'] = 0.01;
                $field['maximum'] = 100;
                $field['suffix'] = '%';
            } else {
                // The amount wears its website's currency, as in Magento's own row.
                $field['prefix'] = $this->symbol($websiteConfig['currency'] ?? '');
                $field['prefixes'] = array_filter(
                    array_map([$this, 'symbol'], (array) ($websiteConfig['currenciesForWebsites'] ?? [])),
                    'strlen'
                );
            }
            $fields[$name] = $field;
        }
        $fields['value_type']['label'] = (string) __('Price Type');
        $fields['price_qty']['positive'] = true;
        // Magento labels the every-group option in capitals ("ALL GROUPS"); the design writes it in sentence case.
        foreach ($fields['cust_group']['options'] as &$option) {
            if ((string) ($option['value'] ?? '') === (string) GroupInterface::CUST_GROUP_ALL) {
                $option['label'] = (string) __('All groups');
            }
        }
        unset($option);
        $rows = $this->prepareRows($rows, $types, $websiteField, $fields['cust_group']);
        if ($rows === null) {
            return null;
        }
        $scoped = (int) $product->getStoreId() !== Store::DEFAULT_STORE_ID;
        if ($scoped) {
            // Magento's dynamic tier rows keep their controls enabled when EAV disables the inherited container.
            $inherited = ($config['globalScope'] ?? null) === false
                && ($config['service'] ?? null) === ['template' => 'ui/form/element/helper/service'];
            $controls = array_diff_key($fields, ['website_id' => true]);
            $editable = $editWebsite && !$product->isReadonly() && $product->getTypeId() !== ScopedComposite::CONFIGURABLE
                && (empty($config['disabled']) || $inherited)
                && !array_filter(array_column($controls, 'disabled')) && !empty($websiteConfig['disabled'])
                && ($websiteConfig['visible'] ?? true) && (int) $websiteField['default'] === $editWebsite;
            $readOnly = $editable
                ? array_filter($rows, static fn (array $row): bool => (int) $row['website_id'] === 0)
                : $rows;
            $scope = [
                'label' => $label,
                'template' => 'Hyva_AdminCompatibility::product/scoped-tier-prices.phtml',
                'pricingRows' => $this->readOnlyRows(
                    $readOnly,
                    $websiteField,
                    $fields['cust_group'],
                    $fields['value_type']
                ),
            ];
            if (!$editable) {
                return $scope;
            }
            $rows = array_values(array_filter(
                $rows,
                static fn (array $row): bool => (int) $row['website_id'] === $editWebsite
            ));
            unset($fields['website_id']);
        }
        $collection['rows'] = $rows;
        $collection['fields'] = array_values($fields);
        $collection['defaults'] = ['website_id' => $websiteField['default']];
        $collection['postFields'] = array_values(array_unique(['website_id', ...array_keys($fields)]));
        $collection['orderKey'] = $collection['delete'] = null;
        $collection['readonly'] = !$scoped && !empty($config['disabled']);
        $collection['add'] = (string) __('Add a tier price');
        $collection['remove'] = (string) __('Remove row %1');
        $collection['emptyTitle'] = (string) __('No tier prices');
        $collection['empty'] = (string) __('Offer a lower price from a quantity, or to one customer group.');
        // Repeating rows under column headings (product/collection/list.phtml): website, customer group, the quantity
        // the price starts from, price type, then the amount, which is a price or a discount depending on the type.
        $collection['layout'] = 'table';
        $collection['columns'] = array_values(array_filter([
            isset($fields['website_id']) ? ['label' => (string) __('Website'), 'paths' => ['website_id']] : null,
            ['label' => (string) __('Customer group'), 'paths' => ['cust_group']],
            ['label' => (string) __('From quantity'), 'paths' => ['price_qty']],
            ['label' => (string) __('Price type'), 'paths' => ['value_type']],
            [
                'label' => (string) __('Price'),
                'paths' => array_keys(array_intersect_key($fields, array_flip(self::AMOUNT_FIELDS)))
            ],
        ]));

        $editor = $this->collections->section([$collection], [], [], [self::PREFIX]);
        return $scoped ? $scope + [
            'websiteEditor' => $editor,
            'websiteLabel' => (string) __(
                'For %1 (%2)',
                $product->getStore()->getWebsite()->getName(),
                $product->getStore()->getBaseCurrencyCode()
            ),
            'inputCount' => $editor['inputCount'],
        ] : ['label' => $label] + $editor;
    }

    /**
     * The tier price group with a draft's rows put back, or null when the draft rows are not valid tier prices.
     *
     * A group this translator did not build is returned unchanged.
     *
     * @param array $group
     * @param mixed $rows The draft's tier price rows.
     * @return array|null
     */
    public function restoreDraft(array $group, mixed $rows): ?array
    {
        $data = $group['data'] ?? [];
        $collection = $data['collections'][0] ?? [];
        if (($group['template'] ?? null) !== 'Hyva_AdminCompatibility::product/collection.phtml'
            || ($collection['name'] ?? null) !== self::PREFIX || count($data['collections']) !== 1
            || !empty($collection['readonly']) || ($collection['post'] ?? true) === false
            || array_diff(['website_id', 'cust_group', 'price_qty', 'value_type'], $collection['postFields'] ?? [])
            || array_diff(
                $collection['postFields'],
                ['website_id', 'cust_group', 'price_qty', 'value_type', ...self::AMOUNT_FIELDS]
            )
        ) {
            return $group;
        }
        if (!is_array($rows) || !array_is_list($rows)) {
            return null;
        }

        $fields = array_column($collection['fields'], null, 'path');
        $types = $this->optionValues($fields['value_type']);
        $groups = $this->optionValues($fields['cust_group']);
        $websites = isset($fields['website_id'])
            ? $this->optionValues($fields['website_id'])
            : [(string) $collection['defaults']['website_id']];
        foreach ($rows as $row) {
            if (!is_array($row) || count($row) !== 5 || !is_string($row['value_type'] ?? null)
                || !in_array($row['value_type'], $types, true) || !in_array($row['website_id'] ?? null, $websites, true)
                || !in_array($row['cust_group'] ?? null, $groups, true) || !$this->isNumber($row['price_qty'] ?? null)
                || !$this->isNumber($row[self::AMOUNT_FIELDS[$row['value_type']]] ?? null)
            ) {
                return null;
            }
        }

        $collection['rows'] = $rows;
        return $this->collections->section([$collection], $data['fields'], $data['markers'], $group['replaces'])
            + $group;
    }

    /**
     * A currency symbol from the website field's config, or '' for anything else (an unresolved ${ } template).
     *
     * @param mixed $value
     * @return string
     */
    private function symbol(mixed $value): string
    {
        return is_string($value) && !str_contains($value, '${') ? trim($value) : '';
    }

    /**
     * The values of a field's options, as strings.
     *
     * @param array $field
     * @return string[]
     */
    private function optionValues(array $field): array
    {
        return array_map('strval', array_column($field['options'], 'value'));
    }

    /**
     * True for a string holding a finite decimal number.
     *
     * @param mixed $value
     * @return bool
     */
    private function isNumber(mixed $value): bool
    {
        return is_string($value) && is_finite((float) $value)
            && preg_match('/\A-?(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)(?:[eE][+-]?[0-9]+)?\z/', $value);
    }

    /**
     * Tier price rows as display cells: website, customer group, quantity, price type and amount labels.
     *
     * @param array $rows
     * @param array $website The website field.
     * @param array $group The customer group field.
     * @param array $type The price type field.
     * @return array<int,array>
     */
    private function readOnlyRows(array $rows, array $website, array $group, array $type): array
    {
        $websites = array_column($website['options'], 'label', 'value');
        $groups = array_column($group['options'], 'label', 'value');
        $types = array_column($type['options'], 'label', 'value');
        return array_map(static function (array $row) use ($websites, $groups, $types): array {
            $kind = $row['value_type'];
            $amount = (string) $row[self::AMOUNT_FIELDS[$kind]];
            return [
                $websites[$row['website_id']],
                $groups[$row['cust_group']],
                $row['price_qty'],
                $types[$kind],
                $kind === 'percent' ? $amount . '%' : $amount,
            ];
        }, $rows);
    }

    /**
     * The stored decimal without its padding (9.000000 becomes 9.00 for a price, 10 for a percentage).
     *
     * Digits that matter are kept, so the posted value is the same number.
     *
     * @param string $value
     * @param int $decimals The fewest decimals to show.
     * @return string
     */
    private function amount(string $value, int $decimals): string
    {
        if (!preg_match('/\A(-?[0-9]*)\.([0-9]+)\z/', $value, $parts)) {
            return $value;
        }
        $fraction = str_pad(rtrim($parts[2], '0'), $decimals, '0');
        return $parts[1] . ($fraction === '' ? '' : '.' . $fraction);
    }

    /**
     * Stored tier prices as editor rows with a price type and a trimmed amount, or null when one does not fit.
     *
     * @param array $rows
     * @param string[] $types The price types the form offers.
     * @param array $website The website field.
     * @param array $group The customer group field.
     * @return array|null
     */
    private function prepareRows(array $rows, array $types, array $website, array $group): ?array
    {
        $websites = $this->optionValues($website);
        $groups = $this->optionValues($group);
        foreach ($rows as &$row) {
            if (!is_array($row)
                || !in_array((string) ($row['website_id'] ?? ''), $websites, true)
                || !in_array((string) ($row['cust_group'] ?? ''), $groups, true)
                || !is_numeric($row['price_qty'] ?? null)
            ) {
                return null;
            }
            $type = (float) ($row['percentage_value'] ?? 0) > 0 ? 'percent' : 'fixed';
            if ($type === 'fixed' && isset($row['website_price'])) {
                $row['price'] = $row['website_price'];
            }
            if (!in_array($type, $types, true) || !is_numeric($row[self::AMOUNT_FIELDS[$type]] ?? null)) {
                return null;
            }
            $row['value_type'] = $type;
            $row[self::AMOUNT_FIELDS[$type]] = $this->amount(
                (string) $row[self::AMOUNT_FIELDS[$type]],
                $type === 'fixed' ? 2 : 0
            );
            unset($row[self::AMOUNT_FIELDS[$type === 'fixed' ? 'percent' : 'fixed']]);
        }
        unset($row);
        return array_values($rows);
    }
}
