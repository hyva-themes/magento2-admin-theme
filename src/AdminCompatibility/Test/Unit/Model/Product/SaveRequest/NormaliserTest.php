<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Product\SaveRequest;

use Hyva\AdminCompatibility\Model\Product\SaveRequest\Normaliser;
use PHPUnit\Framework\TestCase;

class NormaliserTest extends TestCase
{
    private const IMAGE = [
        'value_id' => '7', 'file' => '/a/b/chair.jpg', 'media_type' => 'image', 'entity_id' => '5', 'label' => 'Chair',
        'position' => '1', 'disabled' => '0', 'video_url' => null, 'label_use_default' => 0,
    ];

    public function testPostsAnUntouchedSimpleProductAsMagentosFormDoes(): void
    {
        $record = [
            'product' => [
                'name' => 'Chair', 'material' => '', 'attribute_set_id' => '4', 'product_has_weight' => '1',
                'image' => '/a/b/chair.jpg', 'swatch_image' => 'no_selection',
                'media_gallery' => ['images' => [self::IMAGE]],
            ],
            'is_downloadable' => '0',
            'affect_configurable_product_attributes' => '1',
        ];
        $native = [
            'form_key' => 'k',
            'product' => ['name' => 'Chair', 'product_has_weight' => '1'],
            'hyva_admin_product_revision' => 'token',
            'hyva_admin_scoped_inventory' => 'marker',
        ];

        $post = (new Normaliser())->normalise($native, ['record' => $record, 'useDefault' => []], true, 'simple');

        self::assertSame([
            'form_key' => 'k',
            'product' => [
                'name' => 'Chair', 'product_has_weight' => '1', 'material' => '',
                'media_gallery' => ['images' => ['7' => [
                    'value_id' => '7', 'file' => '/a/b/chair.jpg', 'media_type' => 'image', 'entity_id' => '5',
                    'label' => 'Chair', 'position' => '1', 'disabled' => '0', 'label_use_default' => '0',
                ]]],
                'image' => '/a/b/chair.jpg', 'swatch_image' => 'no_selection',
            ],
            'affect_configurable_product_attributes' => '1',
            'is_downloadable' => '0',
            'new-variations-attribute-set-id' => '4',
            'configurable-matrix-serialized' => '[]',
            'associated_product_ids_serialized' => '[]',
        ], $post);
    }

    public function testKeepsWhatTheEditorPosted(): void
    {
        $record = ['product' => [
            'name' => 'Chair', 'material' => '', 'image' => '/a/b/chair.jpg',
            'media_gallery' => ['images' => [self::IMAGE]],
        ]];
        $native = ['product' => [
            'name' => 'Stool', 'material' => '12', 'image' => '/a/b/stool.jpg', 'product_has_weight' => '0',
            'media_gallery' => ['images' => ['9' => ['file' => '/a/b/stool.jpg']]],
        ]];

        $post = (new Normaliser())->normalise($native, ['record' => $record, 'useDefault' => []], false, 'grouped');

        // A grouped product's form has no weight switch.
        unset($native['product']['product_has_weight']);
        self::assertSame($native, $post);
    }

    public function testLeavesANullProviderValueOutAndPostsAnEmptyString(): void
    {
        // Magento's form posts a module's empty string and leaves its null out of the request.
        $record = ['product' => ['name' => 'Chair', 'vendor_empty' => '', 'vendor_null' => null]];
        $native = ['product' => ['name' => 'Chair']];

        $post = (new Normaliser())->normalise($native, ['record' => $record, 'useDefault' => []], false, 'virtual');

        self::assertSame(['product' => ['name' => 'Chair', 'vendor_empty' => '']], $post);
    }

    public function testAddsTheBookkeepingOfBundleRowsAndTheColumnsTheEditorLeftOut(): void
    {
        $record = [
            'product' => ['name' => 'Kit'],
            'bundle_options' => ['bundle_options' => [[
                'position' => '1', 'option_id' => '3', 'title' => 'Legs', 'type' => 'select',
                'bundle_selections' => [[
                    'selection_id' => '8', 'option_id' => '3', 'product_id' => '41', 'name' => 'Leg',
                    'selection_price_type' => null, 'selection_qty' => 1, 'selection_qty_is_integer' => true,
                ]],
            ]]],
        ];
        $native = [
            'product' => ['name' => 'Kit'],
            'bundle_options' => ['bundle_options' => [[
                'option_id' => '3', 'title' => 'Feet', 'position' => '1', 'type' => 'select',
                'bundle_selections' => [
                    ['selection_id' => '8', 'option_id' => '3', 'product_id' => '41', 'selection_qty' => '2'],
                ],
            ]]],
        ];

        $post = (new Normaliser())->normalise($native, ['record' => $record, 'useDefault' => []], false, 'bundle');

        self::assertSame([[
            'position' => '1', 'option_id' => '3', 'title' => 'Feet', 'type' => 'select',
            'bundle_selections' => [[
                'selection_id' => '8', 'option_id' => '3', 'product_id' => '41', 'name' => 'Leg',
                'selection_price_type' => '0', 'selection_qty' => '2', 'selection_qty_is_integer' => 'true',
                'initialize' => 'true', 'record_id' => '41',
            ]],
            'initialize' => 'true', 'record_id' => '0', 'delete' => '',
            'bundle_button_proxy' => [['entity_id' => '41']],
        ]], $post['bundle_options']['bundle_options']);
    }

    public function testSerialisesUnchangedVariationsAsTheConfigurablePanelDoes(): void
    {
        $record = [
            'product' => [
                'attribute_set_id' => '9',
                'quantity_and_stock_status' => ['qty' => 0.0],
                'configurable_attributes_data' => ['146' => [
                    'attribute_id' => '146', 'code' => 'fabric', 'label' => 'Fabric', 'position' => '0',
                    'values' => ['50' => ['include' => 1, 'value_index' => '50']],
                ]],
            ],
            'affect_configurable_product_attributes' => '1',
            'configurable-matrix' => [['id' => '12', 'sku' => 'chair-linen', 'qty' => 100.0, 'canEdit' => 0]],
            'attributes' => ['146'],
            'attribute_codes' => ['fabric'],
        ];
        $native = [
            'product' => [
                'quantity_and_stock_status' => ['qty' => '0'],
                'configurable_attributes_data' => ['146' => [
                    'attribute_id' => '146', 'id' => '33', 'label' => 'Fabric', 'position' => '0', 'use_default' => '0',
                    'values' => [['value_index' => '50']],
                ]],
            ],
            'attributes' => ['146'],
            'affect_configurable_product_attributes' => '1',
            'associated_product_ids_serialized' => '[12]',
        ];

        $magento = ['record' => $record, 'useDefault' => []];
        $post = (new Normaliser())->normalise($native, $magento, false, 'configurable');

        self::assertSame('', $post['product']['quantity_and_stock_status']['qty']);
        self::assertSame(['146' => [
            'attribute_id' => '146', 'code' => 'fabric', 'label' => 'Fabric', 'position' => '0',
            'values' => ['50' => ['include' => '1', 'value_index' => '50']],
        ]], $post['product']['configurable_attributes_data']);
        self::assertSame(['fabric'], $post['attribute_codes']);
        self::assertSame('["12"]', $post['associated_product_ids_serialized']);
        self::assertSame(
            '[{"id":"12","sku":"chair-linen","qty":100,"canEdit":0,"record_id":0,"image":[]}]',
            $post['configurable-matrix-serialized']
        );
        self::assertSame('9', $post['new-variations-attribute-set-id']);
    }
}
