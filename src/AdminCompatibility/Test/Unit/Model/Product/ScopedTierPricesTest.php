<?php

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Product;

use Hyva\AdminCompatibility\Model\Product\ScopedSaveToken;
use Hyva\AdminCompatibility\Model\Product\ScopedTierPriceEdit;
use Hyva\AdminCompatibility\Model\Product\ScopedTierPrices;
use Hyva\AdminCompatibility\Model\Product\Translator\AdvancedPricing;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Framework\View\Element\UiComponentInterface;
use PHPUnit\Framework\TestCase;

class ScopedTierPricesTest extends TestCase
{
    public function testNeedsNothingToPreserveForATypeWithoutTierPrices(): void
    {
        $tokens = $this->createMock(ScopedSaveToken::class);
        $tokens->expects(self::never())->method('issue');
        $prices = new ScopedTierPrices(
            $tokens,
            $this->createStub(AdvancedPricing::class),
            $this->createStub(ScopedTierPriceEdit::class)
        );
        $form = $this->createStub(UiComponentInterface::class);

        self::assertSame(
            ['marker' => null, 'editProof' => null, 'group' => []],
            $prices->prepare($this->product('configurable', null), $form, ['product' => []])
        );
        // A type Magento stores tier prices for still has to prove its loaded rows.
        self::assertNull($prices->prepare($this->product('simple', null), $form, ['product' => []]));
    }

    private function product(string $type, mixed $tierPrices): Product
    {
        $attribute = $this->createStub(Attribute::class);
        $attribute->method('getApplyTo')->willReturn(['simple', 'virtual', 'bundle', 'downloadable']);
        $resource = $this->createStub(ProductResource::class);
        $resource->method('getAttribute')->willReturn($attribute);
        $product = $this->createStub(Product::class);
        $product->method('getResource')->willReturn($resource);
        $product->method('getTypeId')->willReturn($type);
        $product->method('getOrigData')->willReturn($tierPrices);

        return $product;
    }
}
