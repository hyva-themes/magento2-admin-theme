<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product\Translator;

use Hyva\AdminCompatibility\Model\Product\SectionTranslatorInterface;
use Magento\Catalog\Model\Product;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Store\Model\Store;
use Magento\Ui\Component\Form\Fieldset;

class AdvancedInventory implements SectionTranslatorInterface
{
    private const STOCK_SCOPE = '${$.provider}:data.product.stock_data.';
    private const ALIASES = ['qty', 'is_in_stock'];
    private const USE_CONFIG = [
        'Magento_CatalogInventory/js/components/use-config-settings',
        'Magento_CatalogInventory/js/components/use-config-min-sale-qty',
    ];
    private const COMPONENTS = [
        'Magento_Ui/js/form/element/abstract',
        'Magento_Ui/js/form/element/select',
        'Magento_Ui/js/form/element/single-checkbox',
        'Magento_CatalogInventory/js/components/qty-validator-changer',
    ];

    /**
     * @param array<string, string> $conditionalGroups group components that show their fields only while another
     *     stock field is set, keyed by component, naming the configuration property that refers to that field
     */
    public function __construct(private readonly array $conditionalGroups = [])
    {
    }

    public function translate(?UiComponentInterface $section, array $source, Product $product): ?array
    {
        $stock = $section?->getComponent('stock_data');
        if (!$stock instanceof Fieldset || (int) $product->getStoreId() !== Store::DEFAULT_STORE_ID) {
            return null;
        }
        $record = $source['product'];
        $readonly = (bool) ($this->config($stock)['disabled'] ?? false);
        $data = [
            'managed' => !empty($record['stock_data']['manage_stock']),
            'decimal' => !empty($record['stock_data']['is_qty_decimal']),
            'fields' => [],
        ];
        $fields = $this->fields($stock, $record, $readonly, [], $data['fields']);
        if ($fields === null || (!isset($data['fields']['manage_stock']) && !$readonly)) {
            return null;
        }
        return [
            'label' => (string) ($this->config($section)['options']['title'] ?? __('Advanced Inventory')),
            'template' => 'Hyva_AdminCompatibility::product/stock-inventory.phtml',
            'fields' => $fields,
            'data' => $data,
        ];
    }

    private function fields(
        UiComponentInterface $parent,
        array $record,
        bool $readonly,
        array $depends,
        array &$data
    ): ?array {
        $children = $parent->getChildComponents();
        uasort($children, fn ($a, $b) => ($this->config($a)['sortOrder'] ?? 0) <=> ($this->config($b)['sortOrder'] ?? 0));
        $fields = [];
        foreach ($children as $child) {
            $config = $this->config($child);
            $component = $config['component'] ?? '';
            if (isset($this->conditionalGroups[$component])) {
                $controller = $this->controller($config, $this->conditionalGroups[$component]);
                if ($controller === null || !$child->getChildComponents()) {
                    return null;
                }
                if (!isset($data[$controller])) {
                    // The product type hides the controlling field, so Magento never shows the group either.
                    continue;
                }
                $conditions = array_values(array_unique([...$depends, ...$data[$controller]['depends'], $controller]));
                $nested = $this->fields($child, $record, $readonly || !empty($config['disabled']), $conditions, $data);
                if ($nested === null) {
                    return null;
                }
                array_push($fields, ...$nested);
                continue;
            }
            if (in_array($component, self::USE_CONFIG, true)
                || (!($config['visible'] ?? true) && $child->getName() !== 'min_sale_qty')
            ) {
                continue;
            }
            $visibility = $this->visibility($config);
            if ($visibility === null) {
                return null;
            }
            $conditions = array_unique([...$depends, ...$visibility]);
            if ($child->getChildComponents()) {
                if (!in_array($component, ['', 'uiComponent', 'Magento_Ui/js/form/components/group'], true)
                    || !in_array($config['dataScope'] ?? '', ['', 'stock_data', 'quantity_and_stock_status'], true)
                ) {
                    return null;
                }
                $nested = $this->fields($child, $record, $readonly || !empty($config['disabled']), $conditions, $data);
                if ($nested === null) {
                    return null;
                }
                array_push($fields, ...$nested);
                continue;
            }
            $field = $this->field($child, $parent, $record, $readonly, $conditions, $data);
            if ($field === null) {
                return null;
            }
            $fields[] = $field;
        }
        return $fields;
    }

    private function field(
        UiComponentInterface $node,
        UiComponentInterface $parent,
        array $record,
        bool $readonly,
        array $conditions,
        array &$data
    ): ?array {
        $config = $this->config($node);
        $type = (string) ($config['formElement'] ?? '');
        $scope = explode('.', (string) ($config['dataScope'] ?? ''));
        $key = array_pop($scope);
        $alias = in_array($key, self::ALIASES, true);
        $bucket = $alias ? 'quantity_and_stock_status' : 'stock_data';
        $id = 'product_advanced_inventory_' . $key;
        $rules = array_filter((array) ($config['validation'] ?? []));
        $positive = !empty($rules['validate-nonempty-number-greater-than-zero']);
        unset($rules['validate-nonempty-number-greater-than-zero']);
        if (!preg_match('/\A[a-z][a-z0-9_]*\z/', $key) || isset($data[$key]) || ($scope && $scope !== [$bucket])
            || !in_array($type, ['input', 'select', 'checkbox'], true)
            || !in_array($config['component'] ?? '', self::COMPONENTS, true)
            || ($type === 'checkbox' && ($config['valueMap']['true'] ?? null) !== '1')
            || ($type === 'checkbox' && ($config['valueMap']['false'] ?? null) !== '0')
            || array_diff(array_keys($rules), ['validate-number', 'validate-integer', 'validate-digits',
                'validate-zero-or-greater', 'less-than-equals-to', 'required-entry'])
            || !empty($config['switcherConfig']) || !empty($config['listens'])
        ) {
            return null;
        }

        $value = $record[$bucket][$key] ?? $config['value'] ?? $config['default'] ?? '';
        if (!is_scalar($value)) {
            return null;
        }
        $decimal = ($config['imports']['handleChanges'] ?? '') === self::STOCK_SCOPE . 'is_qty_decimal';
        if ($decimal && empty($record['stock_data']['is_qty_decimal'])) {
            $rules['validate-integer'] = true;
        }
        $disabled = $readonly || !empty($config['disabled']);
        $inherit = $this->inheritance($parent, (string) $node->getName(), $record['stock_data']);
        if ($inherit === false) {
            return null;
        }
        if ($inherit && $inherit['checked'] && $inherit['configured'] !== null) {
            $value = $inherit['configured'];
        }
        $postedName = "product[$bucket][$key]";
        $data[$key] = [
            'id' => $id,
            'name' => $postedName,
            'alias' => $alias,
            'disabled' => $disabled,
            'depends' => array_values($conditions),
            'decimal' => $decimal,
            'maximum' => $decimal && isset($rules['less-than-equals-to']) ? $rules['less-than-equals-to'] : null,
            'positive' => $positive,
            'inherit' => $inherit,
        ];
        return [
            'id' => $id,
            'scope' => $bucket . '.' . $key,
            'scopeLabel' => (string) ($config['scopeLabel'] ?? ''),
            'name' => $id,
            'type' => $type,
            'value' => $value,
            'label' => (string) ($config['label'] ?? ''),
            'notice' => (string) ($config['notice'] ?? ''),
            'options' => (array) ($config['options'] ?? []),
            'valueMap' => (array) ($config['valueMap'] ?? []),
            'validation' => $rules,
            'disabled' => true,
            'required' => !empty($rules['required-entry']),
            'omitUntouched' => false,
            'inventory' => true,
            'hidden' => (bool) array_filter($conditions, static fn (string $condition): bool => empty($record['stock_data'][$condition])),
            'inherit' => $inherit ? array_replace($inherit, ['name' => $id . '_use_config']) : null,
        ];
    }

    private function inheritance(UiComponentInterface $parent, string $name, array $stock): array|false|null
    {
        $field = $parent->getComponent('use_config_' . $name);
        if ($field === null) {
            return null;
        }
        $config = $this->config($field);
        $flag = $config['dataScope'] ?? '';
        $configured = $config['valueFromConfig'] ?? null;
        $groups = [];
        if (!in_array($config['component'] ?? '', self::USE_CONFIG, true)
            || !preg_match('/\Ause_config_[a-z0-9_]+\z/', $flag)
            || !preg_match('/\A[a-z][a-z0-9_]*\z/', (string) ($config['keyInConfiguration'] ?? ''))
            || ($config['valueMap']['true'] ?? null) !== '1' || ($config['valueMap']['false'] ?? null) !== '0'
        ) {
            return false;
        }
        if (is_array($configured) && $name === 'min_sale_qty') {
            $groupField = $parent->getComponent('min_qty_allowed_in_shopping_cart')
                ?->getComponent('record')?->getComponent('customer_group_id');
            if ($groupField === null) {
                return false;
            }
            $labels = array_column($this->config($groupField)['options'] ?? [], 'label', 'value');
            foreach ($configured as $group => $quantity) {
                if (!isset($labels[$group]) || !is_numeric($quantity)) {
                    return false;
                }
                $groups[] = ['label' => (string) $labels[$group], 'value' => (string) $quantity];
            }
            $configured = null;
        }
        if ($configured !== null && !is_scalar($configured)) {
            return false;
        }
        return [
            'name' => "product[stock_data][$flag]",
            'value' => '1',
            'checked' => !empty($stock[$flag] ?? $config['value']),
            'label' => (string) __('Use system value'),
            'configured' => $configured !== null ? (string) $configured : null,
            'groups' => $groups,
        ];
    }

    /**
     * The stock field whose value shows the group, as Scalable Inventory's Deferred Stock Update follows Backorders:
     * the group listens only to that field's value and visibility, and it shows while the field does with a value
     * other than zero.
     */
    private function controller(array $config, string $property): ?string
    {
        $reference = (string) ($config[$property] ?? '');
        $imports = array_diff_key((array) ($config['imports'] ?? []), ['__disableTmpl' => true]);
        $expected = '${$.' . $property . '}:';
        if (!preg_match('/\Ans\s*=\s*\$\{\s*\$\.ns\s*\},\s*index\s*=\s*([a-z][a-z0-9_]*)\z/', $reference, $match)
            || ($config['dataScope'] ?? '') !== 'stock_data'
            || !empty($config['exports']) || !empty($config['links']) || !empty($config['listens'])
            || array_values(array_map(static fn ($link): string => (string) $link, $imports)) !== [$expected . 'value', $expected . 'visible']
        ) {
            return null;
        }
        return $match[1];
    }

    private function visibility(array $config): ?array
    {
        $imports = $config['imports'] ?? [];
        if (!is_array($imports) || array_diff(array_keys($imports), ['visible', 'disabled', 'handleChanges', '__disableTmpl'])) {
            return null;
        }
        $visible = $imports['visible'] ?? null;
        if ($visible === null) {
            return [];
        }
        if (!str_starts_with($visible, self::STOCK_SCOPE)) {
            return null;
        }
        $state = substr($visible, strlen(self::STOCK_SCOPE));
        return preg_match('/\A[a-z][a-z0-9_]*\z/', $state) ? [$state] : null;
    }

    private function config(UiComponentInterface $component): array
    {
        return (array) $component->getData('config');
    }
}
