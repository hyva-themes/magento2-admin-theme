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
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class FormProviderValuesTest extends TestCase
{
    public function testPostsWhatAModuleAddsToTheProductDataWithoutAField(): void
    {
        $attribute = $this->createStub(AbstractAttribute::class);
        $product = $this->createStub(Product::class);
        $product->method('getAttributes')->willReturn(['name' => $attribute, 'description' => $attribute]);

        $values = $this->providerValues($product, [
            'product' => [
                // Attributes: posted by their fields or left as stored (inherited on a store view).
                'name' => 'Chair',
                'description' => 'Not shown',
                'use_config_gift_message_available' => '1',
                // Magento's own data.
                'stock_data' => ['qty' => '5'],
                'current_product_id' => '1',
                'options' => [],
                // A module's values.
                'vendor_hidden' => 'kept',
                'vendor_nested' => ['a' => '1'],
                'vendor_field' => 'from the provider',
            ],
            'links' => ['related' => []],
            'sources' => ['assigned_sources' => [['source_code' => 'default']]],
            'vendor_top' => 'top',
        ], ['product[name]' => true, 'product[vendor_field]' => true], [
            ['fields' => [['replacesPreserved' => 'vendor_owned']], 'replaces' => ['vendor_rows']],
        ]);

        self::assertSame([
            'product[vendor_hidden]' => 'kept',
            'product[vendor_nested][a]' => '1',
            'vendor_top' => 'top',
        ], $values);
    }

    public function testLeavesOutAValueASectionPostsAsItsMarker(): void
    {
        $product = $this->createStub(Product::class);
        $product->method('getAttributes')->willReturn([]);

        // Linked Products' section posts product[hyva_linked_products_present]; the provider value is the same.
        $values = $this->providerValues($product, [
            'product' => ['hyva_linked_products_present' => '1', 'vendor_hidden' => 'kept'],
        ], [], [
            ['fields' => [], 'data' => ['markers' => ['product[hyva_linked_products_present]' => 1]]],
        ]);

        self::assertSame(['product[vendor_hidden]' => 'kept'], $values);
    }

    private function providerValues(Product $product, array $source, array $posted, array $groups): ?array
    {
        $form = (new ReflectionClass(Form::class))->newInstanceWithoutConstructor();
        (function (): void {
            $this->providerRemainder = new ProviderRemainder();
        })->call($form);

        return (fn (): ?array => $this->providerValues($product, $source, $posted, $groups))->call($form);
    }
}
