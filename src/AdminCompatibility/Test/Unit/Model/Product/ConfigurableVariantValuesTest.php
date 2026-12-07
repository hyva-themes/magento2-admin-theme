<?php

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Product;

use Hyva\AdminCompatibility\Model\Product\ConfigurableVariantValues;
use Hyva\AdminCompatibility\Model\Product\Configurations;
use Hyva\AdminCompatibility\Model\Product\ScopedSaveToken;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\CatalogInventory\Api\Data\StockItemInterface;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\InventoryCatalogApi\Model\IsSingleSourceModeInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class ConfigurableVariantValuesTest extends TestCase
{
    private array $issued = [];

    public function testProofsIssuedOnPrepareMatchOnSave(): void
    {
        $values = $this->values([11 => '5.00', 12 => '8.00', 13 => '9.00']);
        $prepared = $values->prepare($this->parent([11, 12, 13]), $this->rows(), ['price', 'qty']);

        self::assertSame([13, 11, 12], array_keys($prepared));
        self::assertCount(3, array_unique($this->issued));
        self::assertTrue($values->matches($this->parent([11, 12, 13]), $this->post([12 => $prepared[12]['proof']])));
    }

    public function testProofFailsWhenVariantSetChanged(): void
    {
        $values = $this->values([11 => '5.00', 12 => '8.00', 13 => '9.00', 14 => '1.00']);
        $prepared = $values->prepare($this->parent([11, 12, 13]), $this->rows(), ['price', 'qty']);

        self::assertFalse($values->matches($this->parent([11, 12, 13, 14]), $this->post([12 => $prepared[12]['proof']])));
    }

    public function testProofFailsWhenVariantIsNotSelected(): void
    {
        $values = $this->values([11 => '5.00', 12 => '8.00', 13 => '9.00']);
        $prepared = $values->prepare($this->parent([11, 12, 13]), $this->rows(), ['price', 'qty']);
        $post = $this->post([12 => $prepared[12]['proof']]);
        $post[Configurations::ASSOCIATED] = json_encode([11, '12', 13]);

        self::assertFalse($values->matches($this->parent([11, 12, 13]), $post));
    }

    private function values(array $prices): ConfigurableVariantValues
    {
        $tokens = $this->createStub(ScopedSaveToken::class);
        $tokens->method('issue')->willReturnCallback(function (Product $product, string $purpose): string {
            $this->issued[] = $purpose;
            return 'proof-' . (count($this->issued) - 1);
        });
        $tokens->method('matches')->willReturnCallback(
            fn (Product $product, string $purpose, string $token): bool =>
                ($this->issued[(int) substr($token, 6)] ?? null) === $purpose
        );
        $mode = $this->createStub(IsSingleSourceModeInterface::class);
        $mode->method('execute')->willReturn(true);
        $products = $this->createStub(ProductRepositoryInterface::class);
        $products->method('getById')->willReturnCallback(function (int $id) use ($prices): Product {
            $child = $this->createStub(Product::class);
            $child->method('getTypeId')->willReturn('simple');
            $child->method('getSku')->willReturn('child-' . $id);
            $child->method('getPrice')->willReturn($prices[$id]);
            return $child;
        });
        $stock = $this->createStub(StockRegistryInterface::class);
        $item = $this->createStub(StockItemInterface::class);
        $item->method('getQty')->willReturn(4.0);
        $stock->method('getStockItem')->willReturn($item);
        return new ConfigurableVariantValues($tokens, $mode, $products, $stock);
    }

    private function parent(array $children): Product
    {
        $type = $this->createStub(Configurable::class);
        $type->method('getChildrenIds')->willReturn([array_combine($children, $children)]);
        $parent = $this->createStub(Product::class);
        $parent->method('getId')->willReturn(7);
        $parent->method('getTypeId')->willReturn(Configurable::TYPE_CODE);
        $parent->method('getStoreId')->willReturn(0);
        $parent->method('getTypeInstance')->willReturn($type);
        return $parent;
    }

    private function rows(): array
    {
        return [
            ['id' => '13', 'sku' => 'child-13', 'price' => '9.00', 'qty' => '4'],
            ['id' => '11', 'sku' => 'child-11', 'price' => '5.00', 'qty' => '4'],
            ['id' => '12', 'sku' => 'child-12', 'price' => '8.00', 'qty' => '4'],
        ];
    }

    private function post(array $proofs): array
    {
        return [
            ConfigurableVariantValues::PROOF => json_encode($proofs),
            Configurations::MATRIX => json_encode(array_map(
                fn (int $id): array => ['id' => $id, 'newProduct' => 0, 'was_changed' => true, 'price' => '6.00'],
                array_keys($proofs)
            )),
            Configurations::ASSOCIATED => json_encode([11, 12, 13]),
        ];
    }
}
