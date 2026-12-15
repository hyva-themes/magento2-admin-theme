<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Form;

use Hyva\AdminCompatibility\Model\Form\UiFormSubmission;
use Magento\Framework\View\Element\UiComponentInterface;
use PHPUnit\Framework\TestCase;

class UiFormSubmissionTest extends TestCase
{
    public function testFillsEachFieldsStartingValueAsMagentosElementsDo(): void
    {
        $form = $this->node('category_form', ['dataScope' => 'data'], [
            $this->node('general', [], [
                $this->field('name', ['formElement' => 'input']),
                $this->field('description', ['formElement' => 'textarea']),
                $this->field('sort_by', ['formElement' => 'select', 'default' => 'position']),
                $this->field('is_anchor', ['formElement' => 'checkbox', 'valueMap' => ['true' => '1', 'false' => '0']]),
                $this->field('display_mode', ['formElement' => 'select', 'options' => [
                    ['value' => 'PRODUCTS', 'label' => 'Products'], ['value' => 'PAGE', 'label' => 'Page'],
                ]]),
                $this->field('materials', ['formElement' => 'multiselect']),
                $this->field('styles', ['formElement' => 'multiselect']),
                $this->field('hidden_off', ['formElement' => 'input', 'componentDisabled' => true]),
            ]),
        ]);

        $result = (new UiFormSubmission())->record($form, [
            'name' => 'Seating',
            'materials' => '12,13',
            'styles' => '',
            'vendor' => 'kept',
        ]);

        self::assertSame([
            'name' => 'Seating',
            'materials' => ['12', '13'],
            'styles' => [],
            'vendor' => 'kept',
            'description' => '',
            'sort_by' => 'position',
            'is_anchor' => '0',
            'display_mode' => 'PRODUCTS',
        ], $result['record']);
        self::assertSame([], $result['useDefault']);
    }

    public function testCollectsTheUseDefaultFlagOfEveryFieldWithTheServiceBox(): void
    {
        $service = ['template' => 'ui/form/element/helper/service'];
        $form = $this->node('category_form', ['dataScope' => 'data'], [
            $this->node('general', [], [
                $this->field('name', ['formElement' => 'input', 'service' => $service, 'disabled' => true]),
                $this->field('meta_title', ['formElement' => 'input', 'service' => $service]),
                $this->field('url_key', ['formElement' => 'input', 'service' => $service, 'serviceDisabled' => true]),
                $this->field('position', ['formElement' => 'input']),
            ]),
        ]);

        $result = (new UiFormSubmission())->record($form, ['name' => 'Seating', 'meta_title' => 'Own']);

        self::assertSame(['name' => '1', 'meta_title' => '0'], $result['useDefault']);
    }

    public function testFollowsSectionScopesAndLeavesFieldsOutsideTheDataScope(): void
    {
        $form = $this->node('product_form', [], [
            $this->node('product-details', ['dataScope' => 'data.product'], [
                $this->node('container_price', ['formElement' => 'container', 'dataScope' => ''], [
                    $this->field('price', ['formElement' => 'input']),
                ]),
            ]),
            // A popup's working fields live outside "data" and are not posted.
            $this->node('attribute_set_modal', ['componentType' => 'modal', 'dataScope' => ''], [
                $this->field('affected_set', [
                    'formElement' => 'checkbox',
                    'valueMap' => ['true' => 'new', 'false' => '0'],
                ]),
            ]),
            $this->node('grouped', ['dataScope' => 'data'], [
                $this->node('links', ['componentType' => 'dynamicRows', 'dataScope' => 'links'], [
                    $this->field('position', ['formElement' => 'input']),
                ]),
            ]),
        ]);

        $result = (new UiFormSubmission())->record($form, ['product' => ['sku' => 'chair']]);

        self::assertSame(['product' => ['sku' => 'chair', 'price' => '']], $result['record']);
    }

    public function testTabsSectionsDefaultToTheirNameAndSkipInvisibleFields(): void
    {
        $form = $this->node('customer_form', [], [
            $this->node('customer', [], [
                $this->field('firstname', ['formElement' => 'input']),
                $this->field('rp_token', ['formElement' => 'hidden', 'visible' => false]),
                $this->field('created_in', ['formElement' => 'input', 'visible' => '0']),
            ]),
        ], ['layout' => ['type' => 'tabs']]);

        $result = (new UiFormSubmission())->record($form, ['customer' => ['created_in' => 'Default Store View']]);

        self::assertSame(['customer' => ['created_in' => 'Default Store View', 'firstname' => '']], $result['record']);
    }

    public function testAppliesCheckedUseConfigSettingsAndDropsAnUntouchedInventoryQuantity(): void
    {
        $useConfig = [
            'formElement' => 'checkbox',
            'component' => 'Magento_CatalogInventory/js/components/use-config-settings',
            'valueMap' => ['true' => '1', 'false' => '0'],
            'valueFromConfig' => 1.0,
        ];
        $form = $this->node('product_form', [], [
            $this->node('product-details', ['dataScope' => 'data.product'], [
                $this->field('qty', [
                    'formElement' => 'input',
                    'dataScope' => 'quantity_and_stock_status.qty',
                    'component' => 'Magento_InventoryCatalogAdminUi/js/product/form/qty',
                ]),
            ]),
            $this->node('advanced_inventory_modal', ['dataScope' => 'data.product'], [
                $this->node('container_qty_increments', ['formElement' => 'container', 'dataScope' => 'stock_data'], [
                    $this->field('qty_increments', ['formElement' => 'input']),
                    $this->field('use_config_qty_increments', $useConfig + [
                        'links' => ['linkedValue' => '${$.provider}:data.product.stock_data.qty_increments'],
                    ]),
                ]),
                $this->node('container_min_qty', ['formElement' => 'container', 'dataScope' => 'stock_data'], [
                    $this->field('min_qty', ['formElement' => 'input']),
                    $this->field('use_config_min_qty', ['valueFromConfig' => 5] + $useConfig + [
                        'links' => ['linkedValue' => '${$.provider}:data.product.stock_data.min_qty'],
                    ]),
                ]),
            ]),
        ]);

        $result = (new UiFormSubmission())->record($form, ['product' => [
            'quantity_and_stock_status' => ['qty' => 93, 'is_in_stock' => 1],
            'stock_data' => [
                'qty_increments' => 0,
                'use_config_qty_increments' => '1',
                'min_qty' => 2,
                'use_config_min_qty' => '0',
            ],
        ]]);

        self::assertSame([
            'quantity_and_stock_status' => ['is_in_stock' => 1],
            'stock_data' => [
                'qty_increments' => '1',
                'use_config_qty_increments' => '1',
                'min_qty' => 2,
                'use_config_min_qty' => '0',
            ],
        ], $result['record']['product']);
    }

    public function testDynamicRowsHoldingAPlainValuePostOneRowForEachCharacter(): void
    {
        $rows = $this->node('min_qty_allowed_in_shopping_cart', ['componentType' => 'dynamicRows'], [
            $this->node('record', ['componentType' => 'container', 'isTemplate' => true], [
                $this->field('customer_group_id', ['formElement' => 'select', 'options' => [
                    ['value' => '32000', 'label' => 'ALL GROUPS'], ['value' => '0', 'label' => 'NOT LOGGED IN'],
                ]]),
                $this->field('min_sale_qty', ['formElement' => 'input']),
            ]),
        ]);
        $form = $this->node('product_form', [], [
            $this->node('advanced_inventory_modal', ['dataScope' => 'data.product.stock_data'], [$rows]),
        ]);

        $result = (new UiFormSubmission())->record($form, ['product' => ['stock_data' => [
            'min_qty_allowed_in_shopping_cart' => '1',
        ]]]);

        self::assertSame([[
            'record_id' => '0',
            'customer_group_id' => '32000',
            'min_sale_qty' => '',
        ]], $result['record']['product']['stock_data']['min_qty_allowed_in_shopping_cart']);
    }

    private function field(string $name, array $config): UiComponentInterface
    {
        return $this->node($name, $config + ['componentType' => 'field']);
    }

    /**
     * @param UiComponentInterface[] $children
     */
    private function node(string $name, array $config, array $children = [], array $data = []): UiComponentInterface
    {
        $named = [];
        foreach ($children as $child) {
            $named[$child->getName()] = $child;
        }
        $data = ['config' => $config] + $data;
        $node = $this->createStub(UiComponentInterface::class);
        $node->method('getName')->willReturn($name);
        $node->method('getChildComponents')->willReturn($named);
        $node->method('getComponent')->willReturnCallback(static fn (string $child) => $named[$child] ?? null);
        $node->method('getData')->willReturnCallback(static function (string $key = '') use ($data) {
            $value = $data;
            foreach ($key === '' ? [] : explode('/', $key) as $part) {
                if (!is_array($value) || !array_key_exists($part, $value)) {
                    return null;
                }
                $value = $value[$part];
            }
            return $value;
        });
        return $node;
    }
}
