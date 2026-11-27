<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\ProductBulkAttribute;

use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Magento\Catalog\Block\Adminhtml\Product\Edit\Action\Attribute\Tab\Inventory as InventoryTab;
use Magento\Customer\Api\Data\GroupInterface;
use Magento\InventoryCatalogAdminUi\ViewModel\IsSingleSourceMode;

class Inventory
{
    public const SINGLE_SOURCE_FIELDS = ['qty', 'notify_stock_qty', 'use_config_notify_stock_qty', 'is_in_stock'];

    public function __construct(
        private readonly LegacyFields $fields,
        private readonly Attributes $attributes
    ) {
    }

    public function translate(InventoryTab $block): ?array
    {
        $mode = $block->getIsSingleSourceModeViewModel();
        if ($block->getFieldSuffix() !== 'inventory' || ($mode && !$mode instanceof IsSingleSourceMode)) {
            return null;
        }
        $rows = [];
        $yesNo = $this->attributes->yesNo();
        $backorders = $this->fields->options($block->getBackordersOption());
        if ($backorders === null) {
            return null;
        }
        foreach ([
            'manage_stock' => [__('Manage Stock'), $yesNo, 'use_config_manage_stock'],
            'qty' => [__('Qty'), [], null],
            'min_qty' => [__('Out-of-Stock Threshold'), [], 'use_config_min_qty'],
            'min_sale_qty' => [__('Minimum Qty Allowed in Shopping Cart'), [], 'use_config_min_sale_qty'],
            'max_sale_qty' => [__('Maximum Qty Allowed in Shopping Cart'), [], 'use_config_max_sale_qty'],
            'is_qty_decimal' => [__('Qty Uses Decimals'), $yesNo, null],
            'backorders' => [__('Backorders'), array_values($backorders), 'use_config_backorders'],
            'notify_stock_qty' => [__('Notify for Quantity Below'), [], 'use_config_notify_stock_qty'],
            'enable_qty_increments' => [__('Enable Qty Increments'), $yesNo, 'use_config_enable_qty_inc'],
            'qty_increments' => [__('Qty Increments'), [], 'use_config_qty_increments'],
            'is_in_stock' => [__('Stock Status'), [
                ['value' => '1', 'label' => __('In Stock')], ['value' => '0', 'label' => __('Out of Stock')],
            ], null],
        ] as $code => [$label, $options, $useConfig]) {
            if (!$block->isAvailable($code) || ($mode && !$mode->execute() && in_array($code, self::SINGLE_SOURCE_FIELDS, true))) {
                continue;
            }
            $value = $code === 'manage_stock' ? $block->getFieldValue($code) : $block->getDefaultConfigValue($code);
            if ($code === 'min_sale_qty' && !is_numeric($value)) {
                $value = json_decode((string) $value, true)[GroupInterface::CUST_GROUP_ALL] ?? 1;
            }
            $rows[] = [
                'id' => 'bulk-inventory-' . $code,
                'name' => 'inventory[' . $code . ']',
                'scope' => $code,
                'scopeLabel' => 'GLOBAL',
                'label' => $label,
                'notice' => '',
                'type' => $options ? 'select' : 'text',
                'value' => $options ? (string) (int) $value : (float) $value,
                'options' => $options,
                'required' => $code === 'qty',
                'disabled' => false,
                'validation' => $options ? [] : ['validate-number' => true],
                'omitUntouched' => false,
                'useConfigName' => $useConfig === null ? null : 'inventory[' . $useConfig . ']',
            ];
        }

        return $rows;
    }
}
