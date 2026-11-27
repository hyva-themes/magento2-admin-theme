<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product\Translator;

use Hyva\AdminCompatibility\Model\Product\ScopedSaveToken;
use Magento\Catalog\Model\Product;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Weee\Model\Attribute\Backend\Weee\Tax;

class FixedProductTax
{
    public const TYPE = 'weee';
    public const MARKER = 'hyva_admin_scoped_fixed_tax';
    public const START = 'hyva_admin_product_payload_start';
    public const END = 'hyva_admin_product_payload_end';

    public function __construct(private readonly ScopedSaveToken $tokens)
    {
    }

    public function token(Product $product): string
    {
        return $this->tokens->issue($product, self::MARKER);
    }

    public function matchesToken(Product $product, string $token): bool
    {
        return $this->tokens->matches($product, self::MARKER, $token);
    }

    public function translate(UiComponentInterface $node, array $source, Product $product, bool $scoped): ?array
    {
        $config = (array) $node->getData('config');
        $code = (string) ($config['code'] ?? '');
        $attribute = $product->getAttributes()[$code] ?? null;
        if (!preg_match('/\A[a-z][a-z0-9_]*\z/', $code) || $code !== $node->getName()
            || $attribute?->getBackendModel() !== Tax::class
            || ($config['component'] ?? null) !== 'Magento_Ui/js/dynamic-rows/dynamic-rows'
            || ($config['componentType'] ?? null) !== 'dynamicRows' || !empty($config['dataScope'])
            || ($config['itemTemplate'] ?? null) !== 'record' || !empty($config['dndConfig']['enabled'])
            || !empty($config['renderDefaultRecord']) || !empty($config['componentDisabled'])
            || array_filter(array_intersect_key($config, array_flip(['imports', 'exports', 'links', 'listens'])))
        ) {
            return null;
        }

        $record = $node->getComponent('record');
        $countryState = $record?->getComponent('countryState');
        $country = (array) $countryState?->getComponent('country')?->getData('config');
        $state = (array) $countryState?->getComponent('state')?->getData('config');
        $amount = (array) $record?->getComponent('value')?->getData('config');
        $website = (array) $record?->getComponent('website_id')?->getData('config');
        if ($this->components($node) !== ['record'] || $this->components($record) !== ['actionDelete', 'countryState', 'value', 'website_id']
            || $this->components($countryState) !== ['country', 'state', 'val']
            || $record?->getData('config/component') !== 'Magento_Ui/js/dynamic-rows/record'
            || $countryState?->getData('config/component') !== 'Magento_Weee/js/fpt-group'
            || $countryState?->getComponent('val')?->getData('config/validation') !== ['validate-fpt-group' => true]
            || $record?->getComponent('actionDelete')?->getData('config/component') !== 'Magento_Ui/js/dynamic-rows/action-delete'
            || !$this->matches($country, 'country', 'Magento_Ui/js/form/element/select', ['required-entry' => true])
            || !$this->matches($state, 'state', 'Magento_Weee/js/regions-tax-select')
            || ($state['filterBy'] ?? null) !== ['field' => 'country']
            || !$this->matches($amount, 'value', 'Magento_Ui/js/form/element/abstract', ['required-entry' => true])
            || ($amount['dataType'] ?? null) !== 'price'
            || !$this->matches($website, 'website_id', 'Magento_Ui/js/form/element/select')
        ) {
            return null;
        }

        $countries = $this->options($country['options'] ?? null);
        $websites = $this->options($website['options'] ?? null);
        $regions = $this->regions($state['options'] ?? null);
        $showWebsite = (bool) ($website['visible'] ?? true);
        if ($countries === null || $websites === null || !isset($websites[0]) || $regions === null
            || (!$showWebsite && count($websites) !== 1)
        ) {
            return null;
        }
        $rows = self::rows($source[$code] ?? [], $countries, $regions, $websites);
        if ($rows === null) {
            return null;
        }

        return [
            'type' => self::TYPE,
            'id' => 'product_' . $code,
            'scope' => $code,
            'name' => 'product[' . $code . ']',
            'label' => (string) ($config['label'] ?? $code),
            'scopeLabel' => (string) ($config['scopeLabel'] ?? ''),
            'notice' => (string) ($config['notice'] ?? ''),
            'required' => (bool) ($config['required'] ?? false),
            'disabled' => $scoped || !empty($config['disabled']) || $product->isLockedAttribute($code),
            'value' => $rows,
            'countries' => $countries,
            'regions' => $regions,
            'regionCaption' => (string) ($state['caption'] ?? '*'),
            'websites' => $websites,
            'showWebsite' => $showWebsite,
            'amountLabel' => (string) ($amount['label'] ?? __('Tax')),
        ];
    }

    public static function restoreRows(array &$posted, array &$field): bool
    {
        $rows = [];
        $pattern = '/\A' . preg_quote($field['name'], '/') . '\[(\d+)\]\[(country|state|website_id|value)\]\z/';
        foreach ($posted as $name => $value) {
            if (preg_match($pattern, $name, $match)) {
                $rows[$match[1]][$match[2]] = $value;
                unset($posted[$name]);
            }
        }
        $restored = self::rows($rows, $field['countries'], $field['regions'], $field['websites']);
        if ($restored === null) {
            return false;
        }
        $field['value'] = $restored;
        return true;
    }

    public function attributes(Product $product): array
    {
        return array_filter($product->getAttributes(), static fn ($attribute): bool =>
            $attribute->getFrontendInput() === self::TYPE);
    }

    private function components(?UiComponentInterface $node): array
    {
        $names = array_keys($node?->getChildComponents() ?? []);
        sort($names);
        return $names;
    }

    private function matches(array $field, string $scope, string $component, array $validation = []): bool
    {
        return ($field['dataScope'] ?? null) === $scope
            && ($field['component'] ?? null) === $component
            && ($field['validation'] ?? []) === $validation
            && empty($field['disabled'])
            && !array_filter(array_intersect_key($field, array_flip(['imports', 'exports', 'links', 'listens'])));
    }

    private function options(mixed $options): ?array
    {
        if (!is_array($options)) {
            return null;
        }
        $result = [];
        foreach ($options as $option) {
            if (!is_array($option) || !isset($option['value'], $option['label'])
                || (!is_string($option['value']) && !is_int($option['value']))
                || !empty($option['disabled']) || array_key_exists($option['value'], $result)
            ) {
                return null;
            }
            $result[$option['value']] = (string) $option['label'];
        }
        return $result;
    }

    private function regions(mixed $options): ?array
    {
        if (!is_array($options)) {
            return null;
        }
        $byCountry = [];
        foreach ($options as $option) {
            if (!is_array($option) || !is_string($option['country'] ?? null)) {
                return null;
            }
            $byCountry[$option['country']][] = $option;
        }
        foreach ($byCountry as &$values) {
            $values = $this->options($values);
            if ($values === null) {
                return null;
            }
        }
        return $byCountry;
    }

    private static function rows(mixed $rows, array $countries, array $regions, array $websites): ?array
    {
        if (!is_array($rows)) {
            return null;
        }

        $result = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !empty($row['delete'])) {
                return null;
            }
            $country = $row['country'] ?? null;
            $state = $row['state'] ?? '0';
            $website = $row['website_id'] ?? null;
            $amount = $row['value'] ?? null;
            if (!is_string($country) || $country === '' || !isset($countries[$country])
                || (!is_int($state) && !is_string($state))
                || ((string) $state !== '0' && !isset($regions[$country][$state]))
                || (!is_int($website) && !is_string($website)) || !isset($websites[$website])
                || !is_numeric($amount)
            ) {
                return null;
            }
            $result[] = ['country' => $country, 'state' => (string) $state, 'website_id' => (string) $website, 'value' => (string) $amount];
        }
        return $result;
    }
}
