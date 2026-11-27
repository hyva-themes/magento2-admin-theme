<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Catalog\Api\Data\ProductCustomOptionInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Type;
use Magento\Catalog\Ui\DataProvider\Product\Form\Modifier\CustomOptions;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;

class ScopedCustomOptions
{
    public const TOKEN = 'hyva_admin_scoped_custom_options';
    private const TITLE = 'title';
    private const PRICE = 'price';
    private const PRICE_TYPE = 'price_type';
    private const PRICE_FIELDS = [self::PRICE => true, self::PRICE_TYPE => true];
    private const PRICE_TYPES = ['fixed', 'percent'];
    private const STATIC_TYPES = [
        ProductCustomOptionInterface::OPTION_TYPE_FIELD,
        ProductCustomOptionInterface::OPTION_TYPE_AREA,
        ProductCustomOptionInterface::OPTION_TYPE_FILE,
        ProductCustomOptionInterface::OPTION_TYPE_DATE,
        ProductCustomOptionInterface::OPTION_TYPE_DATE_TIME,
        ProductCustomOptionInterface::OPTION_TYPE_TIME,
    ];
    private const VALUES = 'values';
    private const OPTION_ID = 'option_id';
    private const CHOICE_ID = 'option_type_id';
    private const TYPES = [Type::TYPE_SIMPLE, Type::TYPE_VIRTUAL];

    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly ScopedSaveToken $tokens
    ) {
    }

    public function prepare(UiComponentInterface $form, array $record, Product $product): ?array
    {
        $websitePrices = $this->usesWebsitePrices($product);
        $options = $this->rows($product);
        if ($options === null) {
            return null;
        }
        $section = $form->getComponent(CustomOptions::GROUP_CUSTOM_OPTIONS_NAME);
        $recordNode = $section?->getComponent(CustomOptions::GRID_OPTIONS_NAME)?->getComponent('record')
            ?->getComponent(CustomOptions::CONTAINER_OPTION);
        $optionLabel = $this->titleLabel(
            $recordNode?->getComponent(CustomOptions::CONTAINER_COMMON_NAME)?->getComponent(self::TITLE),
            'Magento_Catalog/form/element/helper/custom-option-service',
            'Magento_Catalog/component/static-type-input'
        );
        $choiceLabel = $this->titleLabel(
            $recordNode?->getComponent(self::VALUES)?->getComponent('record')?->getComponent(self::TITLE),
            'Magento_Catalog/form/element/helper/custom-option-type-service',
            'Magento_Ui/js/form/element/abstract'
        );
        $prepared = $record[CustomOptions::GRID_OPTIONS_NAME] ?? null;
        $snapshot = $this->snapshot($options, $websitePrices);
        if (!$snapshot || !$section || !($section->getData('config/visible') ?? true) || $optionLabel === null || $choiceLabel === null
            || !is_array($prepared) || $this->snapshot($prepared, $websitePrices) !== $snapshot
        ) {
            return null;
        }

        if ($websitePrices) {
            $staticPrices = $this->priceControls($recordNode?->getComponent(CustomOptions::CONTAINER_TYPE_STATIC_NAME));
            $choicePrices = $this->priceControls($recordNode?->getComponent(self::VALUES)?->getComponent('record'));
            if ($staticPrices === null || $choicePrices === null) {
                return null;
            }
        }
        $fields = [];
        foreach ($options as $option) {
            $id = (int) $option[self::OPTION_ID];
            $path = '[' . $id . ']';
            $context = $option['default_title'];
            $fields[] = $this->title($option, $path, $optionLabel, $context);
            if ($websitePrices && in_array($option['type'], self::STATIC_TYPES, true)) {
                array_push($fields, ...$this->prices($option, $path, $context, $staticPrices));
            }
            foreach ($option[self::VALUES] ?? [] as $choice) {
                $choicePath = $path . '[values][' . $choice[self::CHOICE_ID] . ']';
                $choiceContext = (string) __('%1, %2', $context, $choice['default_title']);
                $fields[] = $this->title($choice, $choicePath, $choiceLabel, $choiceContext);
                if ($websitePrices) {
                    array_push($fields, ...$this->prices($choice, $choicePath, $choiceContext, $choicePrices));
                }
            }
        }

        return [
            'id' => CustomOptions::GROUP_CUSTOM_OPTIONS_NAME,
            'label' => (string) ($section->getData('config/label') ?? __('Customizable Options')),
            'sortOrder' => (int) $section->getData('config/sortOrder'),
            'fields' => $fields,
            'marker' => $this->tokens->issue($product, $this->purpose($options, $websitePrices)),
        ];
    }

    public function forSave(Product $product, string $token, mixed $posted, mixed $defaults): array
    {
        $websitePrices = $this->usesWebsitePrices($product);
        $options = $this->rows($product);
        if ($options === null || !$this->tokens->matches($product, $this->purpose($options, $websitePrices), $token)
            || !is_array($posted) || !is_array($defaults)
        ) {
            throw $this->changed();
        }
        return $this->apply($options, $posted, $defaults, self::OPTION_ID, $websitePrices);
    }

    private function rows(Product $product): ?array
    {
        $store = (int) $product->getStoreId();
        if (!$product->getId() || $store <= 0 || !in_array($store, $product->getStoreIds(), false)
            || !in_array($product->getTypeId(), self::TYPES, true) || $product->getOptionsReadonly()
            || $product->isReadonly()
        ) {
            return null;
        }
        $rows = [];
        foreach ($product->getOptions() ?? [] as $option) {
            $row = $option->getData();
            $values = [];
            if (!$this->validTitleRow($row, self::OPTION_ID)) {
                return null;
            }
            foreach ($option->getValues() ?? [] as $value) {
                $choice = $value->getData();
                if (!$this->validTitleRow($choice, self::CHOICE_ID)
                    || (int) ($choice[self::OPTION_ID] ?? 0) !== (int) $row[self::OPTION_ID]
                ) {
                    return null;
                }
                $values[] = $choice;
            }
            if ($values) {
                $row[self::VALUES] = $values;
            }
            $rows[] = $row;
        }
        return $rows ?: null;
    }

    private function validTitleRow(array $row, string $idKey): bool
    {
        return (int) ($row[$idKey] ?? 0) > 0 && is_string($row[self::TITLE] ?? null)
            && is_string($row['default_title'] ?? null)
            && (($row['store_title'] ?? null) === null || is_string($row['store_title']));
    }

    private function titleLabel(?UiComponentInterface $node, string $template, string $component): ?string
    {
        $config = (array) $node?->getData('config');
        $imports = ['optionId' => self::OPTION_ID];
        if ($template === 'Magento_Catalog/form/element/helper/custom-option-type-service') {
            $imports['optionTypeId'] = self::CHOICE_ID;
        }
        $imports['isUseDefault'] = 'is_use_default';
        $imports = array_map(static fn (string $name): string => '${ $.provider }:${ $.parentScope }.' . $name, $imports)
            + ['__disableTmpl' => array_fill_keys(array_keys($imports), false)];
        if (($config['imports'] ?? null) !== $imports || ($config['service'] ?? []) !== ['template' => $template] || ($config['dataScope'] ?? '') !== self::TITLE
            || ($config['formElement'] ?? '') !== 'input' || ($config['component'] ?? '') !== $component
            || ($config['validation'] ?? []) !== ['required-entry' => true]
            || empty($config['label']) || !($config['visible'] ?? true) || !empty($config['disabled'])
            || !empty($config['componentDisabled']) || !empty($config['switcherConfig'])
            || array_filter(array_intersect_key($config, array_flip(['exports', 'links', 'listens'])))
        ) {
            return null;
        }
        return (string) $config['label'];
    }

    private function usesWebsitePrices(Product $product): bool
    {
        return (int) $this->config->getValue(Store::XML_PATH_PRICE_SCOPE, ScopeInterface::SCOPE_STORE, $product->getStoreId())
            === Store::PRICE_SCOPE_WEBSITE;
    }

    private function priceControls(?UiComponentInterface $node): ?array
    {
        $price = (array) $node?->getComponent(self::PRICE)?->getData('config');
        $type = (array) $node?->getComponent(self::PRICE_TYPE)?->getData('config');
        $component = $type['component'] ?? '';
        $imports = ['priceIndex' => self::PRICE];
        $configurable = $component === 'Magento_ConfigurableProduct/js/components/custom-options-price-type';
        if ($configurable) {
            $imports += [
                'updateOptions' => 'ns = ${ $.ns }, index = configurable-matrix:isEmpty',
                '__disableTmpl' => ['updateOptions' => false],
            ];
        }
        $priceTypeSupported = $component === 'Magento_Catalog/js/components/custom-options-price-type'
            || ($configurable && ($type['isConfigurable'] ?? null) === false && ($type['bannedOptions'] ?? null) === ['percent']);
        if (($price['component'] ?? '') !== 'Magento_Catalog/js/components/custom-options-component'
            || ($price['formElement'] ?? '') !== 'input' || ($price['dataScope'] ?? '') !== self::PRICE
            || ($price['validation'] ?? []) !== ['validate-number' => true] || !empty($price['imports'])
            || !$priceTypeSupported
            || ($type['formElement'] ?? '') !== 'select' || ($type['dataScope'] ?? '') !== self::PRICE_TYPE
            || ($type['imports'] ?? []) !== $imports || !empty($type['validation'])
            || array_column((array) ($type['options'] ?? []), 'value') !== self::PRICE_TYPES
        ) {
            return null;
        }
        foreach ([$price, $type] as $field) {
            if (empty($field['label']) || !($field['visible'] ?? true) || !empty($field['disabled'])
                || !empty($field['componentDisabled']) || !empty($field['switcherConfig'])
                || array_filter(array_intersect_key($field, array_flip(['exports', 'links', 'listens'])))
            ) {
                return null;
            }
        }

        return [$price, $type];
    }

    private function snapshot(array $rows, bool $websitePrices, string $idKey = self::OPTION_ID): array
    {
        $snapshot = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !$this->validTitleRow($row, $idKey) || isset($snapshot[(int) $row[$idKey]])) {
                return [];
            }
            $choices = isset($row[self::VALUES]) && is_array($row[self::VALUES])
                ? $this->snapshot($row[self::VALUES], $websitePrices, self::CHOICE_ID) : [];
            if (!empty($row[self::VALUES]) && !$choices) {
                return [];
            }
            $entry = [$row['type'] ?? null, $row['default_title'], $row['store_title'] ?? null, $row['title'], $choices];
            if ($websitePrices && ($idKey === self::CHOICE_ID || in_array($row['type'] ?? null, self::STATIC_TYPES, true))) {
                if (!is_numeric($row[self::PRICE] ?? null) || !in_array($row[self::PRICE_TYPE] ?? null, self::PRICE_TYPES, true)) {
                    return [];
                }
                $entry[] = [(string) (float) $row[self::PRICE], $row[self::PRICE_TYPE], $row['store_price'] ?? null,
                    $row['default_price'] ?? null];
            }
            $snapshot[(int) $row[$idKey]] = $entry;
        }
        return $snapshot;
    }

    private function purpose(array $options, bool $websitePrices): string
    {
        $scope = $websitePrices ? ':website' : '';
        return self::TOKEN . $scope . ':' . hash('sha256', json_encode($this->snapshot($options, $websitePrices), JSON_THROW_ON_ERROR));
    }

    private function field(string $path, string $name, string $label, string $value): array
    {
        $suffix = $name === self::TITLE ? '' : '_' . $name;
        $code = 'custom_option_' . trim(str_replace(['[', ']'], ['_', ''], $path), '_') . $suffix;
        return [
            'id' => 'product_' . $code,
            'scope' => $code,
            'scopeLabel' => '',
            'name' => 'product[options]' . $path . '[' . $name . ']',
            'label' => $label,
            'notice' => '',
            'type' => 'input',
            'value' => $value,
            'omitUntouched' => false,
            'disabled' => false,
        ];
    }

    private function title(array $row, string $path, string $label, string $context): array
    {
        return $this->field($path, self::TITLE, (string) __('%1 (%2)', $label, $context), $row[self::TITLE]) + [
            'required' => true,
            'validation' => ['required-entry' => true, 'max_text_length' => 255],
            'inherit' => [
                'name' => 'options_use_default' . $path . '[title]',
                'value' => '1',
                'checked' => empty($row['store_title']),
                'label' => __('Use Default Value'),
            ],
        ];
    }

    private function prices(array $row, string $path, string $context, array $controls): array
    {
        [$price, $type] = $controls;
        $amount = $this->field($path, self::PRICE, (string) __('%1 (%2)', $price['label'], $context), (string) $row[self::PRICE]);
        $mode = $this->field($path, self::PRICE_TYPE, (string) __('%1 (%2)', $type['label'], $context), $row[self::PRICE_TYPE]);

        return [
            array_replace($amount, ['scopeLabel' => (string) __('[WEBSITE]'), 'required' => false, 'validation' => $price['validation']]),
            array_replace($mode, ['scopeLabel' => (string) __('[WEBSITE]'), 'type' => 'select',
                'required' => true, 'validation' => [], 'options' => $type['options']]),
        ];
    }

    private function apply(array $rows, array $posted, array $defaults, string $idKey, bool $websitePrices): array
    {
        $allowed = $idKey === self::OPTION_ID ? [self::TITLE => true, self::VALUES => true] : [self::TITLE => true];
        foreach ($rows as &$row) {
            $id = (int) $row[$idKey];
            $data = $posted[$id] ?? [];
            $flags = $defaults[$id] ?? [];
            $priced = $websitePrices && ($idKey === self::CHOICE_ID || in_array($row['type'], self::STATIC_TYPES, true));
            if (!is_array($data) || !is_array($flags) || array_diff_key($data, $allowed + ($priced ? self::PRICE_FIELDS : []))
                || array_diff_key($flags, $allowed) || array_diff_key($flags, $data)
                || array_key_exists(self::TITLE, $data) !== array_key_exists(self::TITLE, $flags)
            ) {
                throw $this->changed();
            }
            $row['is_use_default'] = empty($row['store_title']) ? '1' : '0';
            if (array_key_exists(self::TITLE, $data)) {
                $title = $data[self::TITLE];
                if (!is_string($title) || trim($title) === '' || $title === '0' || !mb_check_encoding($title, 'UTF-8')
                    || mb_strlen($title, 'UTF-8') > 255 || !in_array($flags[self::TITLE], ['1', '0'], true)
                ) {
                    throw $this->changed();
                }
                $row[self::TITLE] = $title;
            }
            if ($priced) {
                $price = $data[self::PRICE] ?? null;
                $type = $data[self::PRICE_TYPE] ?? null;
                if (!is_string($price) || ($price !== '' && !preg_match('/\A-?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)\z/', $price))
                    || !in_array($type, self::PRICE_TYPES, true)
                ) {
                    throw $this->changed();
                }
                $row[self::PRICE] = $price;
                $row[self::PRICE_TYPE] = $type;
            }
            if (isset($row[self::VALUES]) || isset($data[self::VALUES])) {
                $values = $data[self::VALUES] ?? [];
                $useDefaults = $flags[self::VALUES] ?? [];
                if (!is_array($values) || !is_array($useDefaults)) {
                    throw $this->changed();
                }
                $row[self::VALUES] = $this->apply($row[self::VALUES] ?? [], $values, $useDefaults, self::CHOICE_ID, $websitePrices);
            }

            if ($idKey === self::OPTION_ID) {
                // Keep the Default Config price when Magento saves the website price.
                $row['scope'] = ['price' => true];
            } elseif (!$websitePrices) {
                unset($row['price'], $row['price_type']);
            }
            unset($posted[$id], $defaults[$id]);
        }
        unset($row);
        if ($posted || $defaults) {
            throw $this->changed();
        }
        return $rows;
    }

    private function changed(): LocalizedException
    {
        return new LocalizedException(__('The custom options changed. Reload the product before saving.'));
    }
}
