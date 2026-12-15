<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Product;

use Hyva\AdminCompatibility\Model\Form\ProviderRemainder;
use Hyva\AdminCompatibility\Model\Product\Form;
use Magento\Catalog\Model\Product;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class FormProviderValuesTest extends TestCase
{
    public function testPostsTheFormDataTheEditorShowsNoFieldForAsMagentosFormDoes(): void
    {
        $product = $this->createStub(Product::class);
        $product->method('getOptions')->willReturn([]);

        $values = $this->providerValues($product, [
            'product' => [
                // Attributes: a shown one is posted by its field, the others go as they are.
                'name' => 'Chair',
                'description' => 'Not shown',
                'use_config_gift_message_available' => '1',
                // Data the editor posts in its own way.
                'stock_data' => ['qty' => '5'],
                'options' => [],
                // Magento's own values and a module's.
                'current_product_id' => '1',
                'affect_product_custom_options' => '1',
                'vendor_hidden' => 'kept',
                'vendor_nested' => ['a' => '1'],
                'vendor_field' => 'from the provider',
            ],
            'links' => ['related' => []],
            'sources' => ['assigned_sources' => [['source_code' => 'default']]],
            'salable_quantity' => [['stock_id' => '1', 'qty' => 5]],
            'vendor_top' => 'top',
        ], ['product[name]' => true, 'product[vendor_field]' => true], [
            ['fields' => [['replacesPreserved' => 'vendor_owned']], 'replaces' => ['vendor_rows']],
        ], ['meta_title' => '1', 'name' => '0'], ['use_default[name]' => true]);

        self::assertSame([
            'product[description]' => 'Not shown',
            'product[use_config_gift_message_available]' => '1',
            'product[current_product_id]' => '1',
            'product[vendor_hidden]' => 'kept',
            'product[vendor_nested][a]' => '1',
            'product[affect_product_custom_options]' => '1',
            'salable_quantity[0][stock_id]' => '1',
            'salable_quantity[0][qty]' => '5',
            'vendor_top' => 'top',
            'use_default[meta_title]' => '1',
        ], $values);
    }

    public function testLeavesOutAValueASectionPostsAsItsMarker(): void
    {
        $product = $this->createStub(Product::class);
        $product->method('getOptions')->willReturn([]);

        // Linked Products' section posts product[hyva_linked_products_present]; the provider value is the same.
        $values = $this->providerValues($product, [
            'product' => ['hyva_linked_products_present' => '1', 'vendor_hidden' => 'kept'],
        ], [], [
            ['fields' => [], 'data' => ['markers' => ['product[hyva_linked_products_present]' => 1]]],
        ]);

        self::assertSame(['product[vendor_hidden]' => 'kept'], $values);
    }

    private function providerValues(
        Product $product,
        array $source,
        array $posted,
        array $groups,
        array $useDefault = [],
        array $inherit = []
    ): ?array {
        $form = (new ReflectionClass(Form::class))->newInstanceWithoutConstructor();
        (function (): void {
            $this->providerRemainder = new ProviderRemainder();
        })->call($form);
        $submission = ['record' => $source, 'useDefault' => $useDefault];

        return (fn (): ?array => $this->providerValues($product, $submission, $posted + $inherit, $groups))
            ->call($form);
    }
}
