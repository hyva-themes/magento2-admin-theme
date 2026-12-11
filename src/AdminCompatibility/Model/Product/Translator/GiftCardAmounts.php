<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product\Translator;

use Hyva\AdminCompatibility\Model\Product\RowFieldInterface;
use Magento\Catalog\Model\Product;
use Magento\Framework\View\Element\UiComponentInterface;

/**
 * Adobe Commerce gift card amounts (Magento_GiftCard): one row per amount and website. Rows Magento loaded keep the
 * values its dynamic rows post with them; a removed row is not posted, as in Magento.
 */
class GiftCardAmounts implements RowFieldInterface
{
    public const TEMPLATE = 'Hyva_AdminCompatibility::product/amount-rows.phtml';
    private const BACKEND = \Magento\GiftCard\Model\Attribute\Backend\Giftcard\Amount::class;
    private const RULES = ['validate-greater-than-zero' => true, 'required-entry' => true, 'validate-number' => true];
    private const SAVED_KEYS = ['value_id', 'attribute_id', 'row_id', 'website_value'];

    public function translate(UiComponentInterface $node, array $record, Product $product, bool $scoped): ?array
    {
        $config = (array) $node->getData('config');
        $code = (string) $node->getName();
        $attribute = $product->getAttributes()[$code] ?? null;
        if ($attribute?->getBackendModel() !== self::BACKEND || $product->isLockedAttribute($code)
            || ($config['component'] ?? null) !== 'Magento_Ui/js/dynamic-rows/dynamic-rows'
            || ($config['componentType'] ?? null) !== 'dynamicRows' || !empty($config['dataScope'])
            || ($config['itemTemplate'] ?? null) !== 'record' || !empty($config['dndConfig']['enabled'])
            || !empty($config['renderDefaultRecord']) || !empty($config['disabled']) || !empty($config['componentDisabled'])
            || array_filter(array_intersect_key($config, array_flip(['imports', 'exports', 'links', 'listens', 'switcherConfig'])))
        ) {
            return null;
        }
        $row = $node->getComponent('record');
        $amount = (array) $row?->getComponent('value')?->getData('config');
        $website = (array) $row?->getComponent('website_id')?->getData('config');
        $delete = (array) $row?->getComponent('actionDelete')?->getData('config');
        $plain = static fn (array $settings): bool => empty($settings['disabled'])
            && !array_filter(array_intersect_key($settings, array_flip(['imports', 'exports', 'links', 'listens', 'switcherConfig'])));
        if ($this->names($node) !== ['record'] || $this->names($row) !== ['actionDelete', 'value', 'website_id']
            || ($row?->getData('config/dataScope') ?? '') !== '' || !$plain((array) $row?->getData('config'))
            || ($amount['dataScope'] ?? null) !== 'value' || ($amount['formElement'] ?? null) !== 'input'
            || ($amount['component'] ?? null) !== 'Magento_Ui/js/form/element/abstract'
            || array_filter((array) ($amount['validation'] ?? [])) !== self::RULES || !$plain($amount)
            || ($website['dataScope'] ?? null) !== 'website_id' || ($website['formElement'] ?? null) !== 'select'
            || ($website['component'] ?? null) !== 'Magento_Ui/js/form/element/select' || !$plain($website)
            || ($delete['component'] ?? null) !== 'Magento_Ui/js/dynamic-rows/action-delete'
            || ($delete['dataScope'] ?? null) !== 'delete'
        ) {
            return null;
        }
        $websites = $this->options($website['options'] ?? null);
        $showWebsite = (bool) ($website['visible'] ?? true);
        if (!$websites || (!$showWebsite && count($websites) !== 1)) {
            return null;
        }
        $rows = $this->rows($record[$code] ?? [], $websites, true);
        if ($rows === null) {
            return null;
        }

        return [
            'type' => 'rows',
            'rowField' => $code,
            'nativeTemplate' => self::TEMPLATE,
            'id' => 'product_' . $code,
            'scope' => $code,
            'scopeLabel' => (string) ($config['scopeLabel'] ?? ''),
            'name' => 'product[' . $code . ']',
            'label' => (string) ($config['label'] ?? __('Amount')),
            'notice' => (string) ($config['notice'] ?? ''),
            'value' => $rows,
            'options' => [],
            'websites' => $websites,
            'showWebsite' => $showWebsite,
            'addLabel' => (string) ($config['addButtonLabel'] ?? __('Add Amount')),
            'amountLabel' => (string) ($amount['label'] ?? __('Amount')),
            'addBefore' => is_string($amount['addbefore'] ?? null) && mb_strlen($amount['addbefore']) <= 4
                ? $amount['addbefore'] : '',
            'validation' => [],
            'valueMap' => [],
            'required' => false,
            'disabled' => false,
            'omitUntouched' => false,
            'inputCount' => count($rows) * (2 + count(self::SAVED_KEYS) + 1),
        ];
    }

    public function restoreRows(array &$posted, array &$field): bool
    {
        $submitted = [];
        $keys = implode('|', ['value', 'website_id', 'initialize', ...self::SAVED_KEYS]);
        $pattern = '/\A' . preg_quote($field['name'], '/') . '\[(\d+)\]\[(' . $keys . ')\]\z/';
        foreach ($posted as $name => $value) {
            if (preg_match($pattern, (string) $name, $match)) {
                $submitted[(int) $match[1]][$match[2]] = $value;
                unset($posted[$name]);
            }
        }
        ksort($submitted);
        $saved = [];
        foreach ($field['value'] as $row) {
            if (isset($row['saved']['value_id'])) {
                $saved[$row['saved']['value_id']] = $row['saved'];
            }
        }
        $rows = [];
        foreach ($submitted as $row) {
            $initialize = $row['initialize'] ?? null;
            unset($row['initialize']);
            $kept = array_intersect_key($row, array_flip(self::SAVED_KEYS));
            $original = $saved[$kept['value_id'] ?? ''] ?? null;
            ksort($kept);
            if ($original !== null) {
                ksort($original);
            }
            // A row Magento loaded comes back with the values it was loaded with; a new one has none of them.
            if ($kept ? ($initialize !== 'true' || $original !== $kept) : $initialize !== null) {
                return false;
            }
            $rows[] = $row;
        }
        $restored = $this->rows($rows, $field['websites'], false);
        if ($restored === null) {
            return false;
        }
        $field['value'] = $restored;
        $field['inputCount'] = count($restored) * (2 + count(self::SAVED_KEYS) + 1);
        return true;
    }

    private function names(?UiComponentInterface $node): array
    {
        $names = array_map('strval', array_keys($node?->getChildComponents() ?? []));
        sort($names);
        return $names;
    }

    private function options(mixed $options): ?array
    {
        if (!is_array($options)) {
            return null;
        }
        $result = [];
        foreach ($options as $option) {
            if (!is_array($option) || !isset($option['value'], $option['label']) || !is_scalar($option['value'])
                || !empty($option['disabled']) || array_key_exists((string) $option['value'], $result)
            ) {
                return null;
            }
            $result[(string) $option['value']] = (string) $option['label'];
        }
        return $result;
    }

    /**
     * @param bool $loaded rows as Magento's provider prepared them, rather than as the editor posted them
     */
    private function rows(mixed $rows, array $websites, bool $loaded): ?array
    {
        if (!is_array($rows) || !array_is_list($rows)) {
            return null;
        }
        $result = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !empty($row['delete'])
                || array_diff(array_keys($row), ['value', 'website_id', ...self::SAVED_KEYS])
            ) {
                return null;
            }
            $value = $row['value'] ?? null;
            $website = $row['website_id'] ?? null;
            if ((!is_string($value) && !is_int($value) && !is_float($value)) || (!$loaded && !is_numeric($value) && $value !== '')
                || (!is_string($website) && !is_int($website)) || !isset($websites[(string) $website])
            ) {
                return null;
            }
            $saved = [];
            foreach (self::SAVED_KEYS as $key) {
                if (array_key_exists($key, $row)) {
                    if (!is_scalar($row[$key])) {
                        return null;
                    }
                    $saved[$key] = (string) $row[$key];
                }
            }
            if ($saved && (!isset($saved['value_id']) || count($saved) !== count(self::SAVED_KEYS))) {
                return null;
            }
            $result[] = ['value' => (string) $value, 'website_id' => (string) $website, 'saved' => $saved];
        }
        return $result;
    }
}
