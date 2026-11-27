<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\CatalogInventory\Model\Source\StockConfiguration;
use Magento\Framework\View\Element\UiComponentInterface;

class CreationDefaults
{
    public function getAttributeSets(UiComponentInterface $form): array
    {
        foreach ($form->getChildComponents() as $group) {
            $config = $group->getComponent('attribute_set_id')?->getData('config') ?? [];
            if (($config['component'] ?? '') === 'Magento_Catalog/js/components/attribute-set-select'
                && ($config['dataScope'] ?? '') === 'attribute_set_id' && ($config['formElement'] ?? '') === 'select'
                && ($config['visible'] ?? true) && empty($config['multiple']) && empty($config['disabled'])
                && empty($config['componentDisabled'])
            ) {
                return $config['options'] ?? [];
            }
        }
        return [];
    }

    public function apply(UiComponentInterface $form, array $record): array
    {
        $stock = $form->getComponent('advanced_inventory_modal')?->getComponent('stock_data');
        $record['stock_data'] = ($record['stock_data'] ?? []) + ($stock ? $this->stockDefaults($stock) : []);
        if (!is_array($record['stock_data']['min_qty_allowed_in_shopping_cart'] ?? null)) {
            unset($record['stock_data']['min_qty_allowed_in_shopping_cart']);
        }
        $record['quantity_and_stock_status'] ??= [];

        return $record;
    }

    private function stockDefaults(UiComponentInterface $container): array
    {
        $defaults = [];
        foreach ($container->getChildComponents() as $component) {
            if ($component->getChildComponents()) {
                $defaults += $this->stockDefaults($component);
                continue;
            }
            $config = $component->getData('config');
            $scope = $config['dataScope'] ?? '';
            $scope = str_starts_with($scope, 'stock_data.') ? substr($scope, strlen('stock_data.')) : $scope;
            $value = $config['value'] ?? $config['default'] ?? null;
            if (!preg_match('/\A[a-z][a-z0-9_]*\z/', $scope) || in_array($scope, ['qty', 'is_in_stock'], true)) {
                continue;
            }
            if ($value instanceof StockConfiguration) {
                $value = $value->getValue($scope);
            }
            if (is_scalar($value)) {
                $defaults[$scope] = $value;
            }
        }

        return $defaults;
    }
}
