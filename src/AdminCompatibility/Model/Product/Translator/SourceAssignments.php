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
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Store\Model\Store;

class SourceAssignments implements SectionTranslatorInterface
{
    private const PREFIX = 'sources[assigned_sources]';
    private const FIELDS = ['name', 'source_status', 'status', 'quantity'];
    private const NOTIFICATION = ['notify_stock_qty', 'notify_stock_qty_use_default'];

    public function __construct(private readonly AuthorizationInterface $authorization)
    {
    }

    public function translate(?UiComponentInterface $section, array $source, Product $product): ?array
    {
        if ($section === null || $product->getInventoryReadonly()
            || (int) $product->getStoreId() !== Store::DEFAULT_STORE_ID
        ) {
            return null;
        }
        $rowsComponent = $section->getComponent('assigned_sources');
        $record = $rowsComponent?->getComponent('record');
        $modal = $section->getComponent('assign_sources_modal');
        $listing = $modal?->getComponent('assign_sources_grid');
        if ($record === null || $listing === null
            || ($this->config($section)['dataScope'] ?? '') !== 'data.sources'
            || ($this->config($rowsComponent)['identificationProperty'] ?? '') !== 'source_code'
            || ($this->config($listing)['ns'] ?? '') !== 'inventory_source_listing'
        ) {
            return null;
        }
        $fields = $this->fields($record);
        $notification = isset($fields['notify_stock_qty'], $fields['notify_stock_qty_use_default']);
        if (array_diff(self::FIELDS, array_keys($fields))
            || array_diff(array_keys($fields), $notification ? [...self::FIELDS, ...self::NOTIFICATION] : self::FIELDS)
        ) {
            return null;
        }
        $quantity = $fields['quantity'];
        $status = (array) ($fields['status']['options'] ?? []);
        $maximum = $quantity['validation']['less-than-equals-to'] ?? null;
        if (($quantity['component'] ?? '') !== 'Magento_InventoryCatalogAdminUi/js/product/form/sources/qty'
            || !is_numeric($maximum) || array_map('strval', array_column($status, 'value')) !== ['1', '0']
        ) {
            return null;
        }
        $defaultThreshold = $notification ? ($fields['notify_stock_qty_use_default']['valueFromConfig'] ?? null) : null;
        if ($notification && !is_numeric($defaultThreshold)) {
            return null;
        }
        $rows = $source['sources']['assigned_sources'] ?? (!$product->getId() ? [] : null);
        $rows = is_array($rows) ? $this->rows($rows, $notification) : null;
        if ($rows === null) {
            return null;
        }
        $options = $this->config($modal)['options'] ?? [];
        return [
            'template' => 'Hyva_AdminCompatibility::product/source-assignments.phtml',
            'data' => [
                'prefix' => self::PREFIX,
                'rows' => $rows,
                'maximum' => $maximum,
                'manageStock' => !empty($source['product']['stock_data']['manage_stock']),
                'decimal' => !empty($source['product']['stock_data']['is_qty_decimal']),
                'status' => array_map(static fn (array $option): array => [
                    'value' => (string) $option['value'],
                    'label' => (string) $option['label'],
                ], $status),
                'notification' => $notification,
                'defaultThreshold' => $defaultThreshold,
                'picker' => $this->authorization->isAllowed('Magento_InventoryApi::source') ? [
                    'url' => $this->config($listing)['render_url'] ?? $section->getContext()->getUrl('mui/index/render'),
                    'namespace' => 'inventory_source_listing',
                    'label' => (string) ($options['title'] ?? __('Assign Sources')),
                ] : null,
            ],
            'inputCount' => count($rows) * ($notification ? 5 : 3),
        ];
    }

    private function rows(array $rows, bool $notification): ?array
    {
        $prepared = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                return null;
            }
            $code = $row['source_code'] ?? null;
            $status = $this->flag($row['status'] ?? null);
            $enabled = $this->flag($row['source_status'] ?? null);
            if (!is_string($code) || $code === '' || isset($prepared[$code])
                || !is_scalar($row['name'] ?? null) || $enabled === null
                || !is_numeric($row['quantity'] ?? null) || $status === null
            ) {
                return null;
            }
            $entry = [
                'name' => (string) $row['name'],
                'enabled' => $enabled === '1',
                'values' => ['source_code' => $code, 'status' => $status, 'quantity' => (string) $row['quantity']],
            ];
            if ($notification) {
                $flag = $this->flag($row['notify_stock_qty_use_default'] ?? null);
                if ($flag === null || !is_numeric($row['notify_stock_qty'] ?? null)) {
                    return null;
                }
                $entry['values']['notify_stock_qty'] = (string) $row['notify_stock_qty'];
                $entry['values']['notify_stock_qty_use_default'] = $flag;
            }
            $prepared[$code] = $entry;
        }
        return array_values($prepared);
    }

    private function fields(UiComponentInterface $node): array
    {
        $fields = [];
        foreach ($node->getChildComponents() as $child) {
            $config = $this->config($child);
            if (!($config['visible'] ?? true) || ($config['formElement'] ?? '') === 'actionDelete') {
                continue;
            }
            if ($child->getChildComponents()) {
                $fields += $this->fields($child);
            } else {
                $fields[$config['dataScope'] ?? $child->getName()] = $config;
            }
        }
        return $fields;
    }

    private function flag(mixed $value): ?string
    {
        return match ($value) {
            true, 1, '1' => '1',
            false, 0, '0' => '0',
            default => null,
        };
    }

    private function config(UiComponentInterface $node): array
    {
        return (array) $node->getData('config');
    }
}
