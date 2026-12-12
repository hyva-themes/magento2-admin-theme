<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Product;

use Hyva\AdminCompatibility\Model\Product\ConfigurableDraft;
use Hyva\AdminCompatibility\Model\Product\ConfigurableSourceQuantities;
use Hyva\AdminCompatibility\Model\Product\ConfigurableVariantValues;
use Hyva\AdminCompatibility\Model\Product\RelationshipDraft;
use Hyva\AdminCompatibility\Model\Product\ScopedSaveToken;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\AttributeSet\Options as AttributeSets;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\InventoryCatalogApi\Model\IsSingleSourceModeInterface;
use PHPUnit\Framework\TestCase;

/**
 * Status, price and quantity edits of a rejected save were not saved (they go with their product), so they come back
 * staged on the restored page, and are posted again.
 */
class ConfigurableDraftVariantEditsTest extends TestCase
{
    public function testStagesEditsThatWereNotSaved(): void
    {
        $matrix = [
            ['id' => 11, 'newProduct' => 0, 'was_changed' => true, 'status' => 2],
            ['id' => 12, 'newProduct' => 0, 'was_changed' => true, 'price' => '22', 'qty' => '7'],
        ];
        $group = $this->draft()->restore($this->product(), $this->group(), $this->posted($matrix, '{"12":"proof-12"}'));

        self::assertSame(
            ['statuses' => [11 => 2], 'values' => [12 => ['price' => '22', 'qty' => '7']]],
            $group['data']['variantDraft']
        );
        // The page posts the same matrix and proofs again.
        self::assertSame(json_encode($matrix), $group['data']['preserved']['configurable-matrix-serialized']);
        self::assertSame('{"12":"proof-12"}', $group['data']['preserved'][ConfigurableVariantValues::PROOF]);
    }

    public function testStagesNothingForEditsTheSaveKeptAnyway(): void
    {
        $matrix = [
            ['id' => 11, 'newProduct' => 0, 'was_changed' => true, 'status' => 1],
            ['id' => 12, 'newProduct' => 0, 'was_changed' => true, 'price' => '10', 'qty' => '10'],
        ];
        $group = $this->draft()->restore($this->product(), $this->group(), $this->posted($matrix, '{"12":"proof-12"}'));

        self::assertNotNull($group);
        self::assertArrayNotHasKey('variantDraft', $group['data']);
    }

    public function testLeavesOutAMatrixThePageDoesNotPost(): void
    {
        $draft = $this->draft();
        // An unknown status.
        self::assertNull($draft->restore($this->product(), $this->group(), $this->posted([
            ['id' => 11, 'newProduct' => 0, 'was_changed' => true, 'status' => 3],
        ])));
        // A value change without its proof.
        self::assertNull($draft->restore($this->product(), $this->group(), $this->posted([
            ['id' => 12, 'newProduct' => 0, 'was_changed' => true, 'price' => '22'],
        ])));
        // A proof without its change.
        self::assertNull($draft->restore($this->product(), $this->group(), $this->posted([
            ['id' => 11, 'newProduct' => 0, 'was_changed' => true, 'status' => 2],
        ], '{"12":"proof-12"}')));
        // A variation that is not linked.
        self::assertNull($draft->restore($this->product(), $this->group(), $this->posted([
            ['id' => 99, 'newProduct' => 0, 'was_changed' => true, 'status' => 2],
        ])));
    }

    private function posted(array $matrix, ?string $proofs = null): array
    {
        return array_filter([
            'associated_product_ids_serialized' => '[11,12]',
            'configurable-matrix-serialized' => json_encode($matrix),
            ConfigurableVariantValues::PROOF => $proofs,
        ], static fn ($value): bool => $value !== null);
    }

    private function group(): array
    {
        return [
            'template' => 'Hyva_AdminCompatibility::product/widgets/configurations.phtml',
            'data' => [
                'configurable' => true,
                'rowActions' => true,
                'rows' => [['id' => 11, 'status' => 1], ['id' => 12, 'status' => 1]],
                'valueEditors' => [12 => ['price' => '10', 'qty' => '10', 'proof' => 'proof-12']],
                'inputs' => [
                    'associated_product_ids_serialized' => '[11,12]', 'configurable-matrix-serialized' => '[]'
                ],
            ],
        ];
    }

    private function product(): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('getStoreId')->willReturn(0);
        $product->method('getId')->willReturn(40);
        return $product;
    }

    private function draft(): ConfigurableDraft
    {
        return new ConfigurableDraft(
            $this->createStub(RelationshipDraft::class),
            $this->createStub(ConfigurableSourceQuantities::class),
            new ConfigurableVariantValues(
                $this->createStub(ScopedSaveToken::class),
                $this->createStub(IsSingleSourceModeInterface::class),
                $this->createStub(ProductRepositoryInterface::class),
                $this->createStub(StockRegistryInterface::class)
            ),
            $this->createStub(AttributeSets::class)
        );
    }
}
