<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Product;

use Hyva\AdminCompatibility\Model\Product\ConfigurableExpansion;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\InventoryApi\Api\SourceItemRepositoryInterface;
use PHPUnit\Framework\TestCase;

/**
 * Edit configurations starts from these choices: the script classifies each variant as kept, new or removed by its
 * variation key against the values chosen, so the keys and the options in use must be exactly those stored.
 */
class ConfigurableExpansionTest extends TestCase
{
    private const SET = 9;

    /** @var array<int, array<string, string>> */
    private array $children = [];

    public function testListsTheOptionsInUseFirstWithTheirValuesAndTheOthersAfterThem(): void
    {
        $edit = $this->expansion([
            11 => ['fabric' => '50', 'style' => '39'],
            12 => ['fabric' => '51', 'style' => '39'],
        ])->edit($this->parent([154 => 0, 150 => 1]), $this->choices());

        self::assertSame([154, 150], $edit['current']);
        self::assertSame(['fabric', 'style', 'color'], array_column($edit['attributes'], 'code'));
        // Each option keeps its own label (Magento's wizard posts it), not the product's stored label.
        self::assertSame(['Fabric', 'Style', 'Colour'], array_column($edit['attributes'], 'label'));
        // Values in use are current and can be un-chosen: none is locked as when adding variants.
        self::assertSame(
            [['value' => '50', 'label' => 'Bouclé', 'current' => true], ['value' => '51', 'label' => 'Linen', 'current' => true],
             ['value' => '52', 'label' => 'Velvet', 'current' => false]],
            $edit['attributes'][0]['options']
        );
        self::assertSame(['value' => '39', 'label' => 'Modern', 'current' => true], $edit['attributes'][1]['options'][0]);
        self::assertSame(['value' => '92', 'label' => 'Nordic', 'current' => false], $edit['attributes'][1]['options'][1]);
        // An option not in use can be added; it comes as the attribute set offers it.
        self::assertSame($this->choices()[2], $edit['attributes'][2]);
    }

    public function testGivesEachLinkedVariantTheKeyMagentoMatchesItBy(): void
    {
        $edit = $this->expansion([
            11 => ['fabric' => '50', 'style' => '92'],
            12 => ['fabric' => '51', 'style' => '39'],
        ])->edit($this->parent([154 => 0, 150 => 1]), $this->choices());

        // Value IDs sorted as text: "50-92", not "92-50" or by option.
        self::assertSame([
            ['id' => 11, 'key' => '50-92', 'sku' => 'chair-11'],
            ['id' => 12, 'key' => '39-51', 'sku' => 'chair-12'],
        ], $edit['retained']);
    }

    public function testEditsAProductWithOneOptionSoAnotherCanBeAddedOrItRemoved(): void
    {
        $edit = $this->expansion([11 => ['fabric' => '50'], 12 => ['fabric' => '52']])
            ->edit($this->parent([154 => 0]), $this->choices());

        self::assertSame([154], $edit['current']);
        self::assertSame(['fabric', 'style', 'color'], array_column($edit['attributes'], 'code'));
        self::assertSame(['50', '52'], array_column($edit['retained'], 'key'));
    }

    public function testLeavesToMagentoVariantsItCannotAccountFor(): void
    {
        $choices = $this->choices();
        // A variant without a value for an option in use.
        self::assertNull($this->expansion([11 => ['fabric' => '50', 'style' => '']])->edit($this->parent([154 => 0, 150 => 1]), $choices));
        // Two variants with the same values.
        self::assertNull($this->expansion([11 => ['fabric' => '50'], 12 => ['fabric' => '50']])->edit($this->parent([154 => 0]), $choices));
        // A variant from another attribute set.
        self::assertNull($this->expansion([11 => ['fabric' => '50']], 4)->edit($this->parent([154 => 0]), $choices));
        // An option in use that the attribute set no longer offers.
        self::assertNull($this->expansion([11 => ['fabric' => '50']])->edit($this->parent([154 => 0]), [$choices[1]]));
        // Options stored out of order.
        self::assertNull($this->expansion([11 => ['fabric' => '50', 'style' => '39']])->edit($this->parent([154 => 1, 150 => 0]), $choices));
        // No variants.
        self::assertNull($this->expansion([])->edit($this->parent([154 => 0]), $choices));
    }

    private function choices(): array
    {
        return [
            ['id' => 154, 'code' => 'fabric', 'label' => 'Fabric', 'options' => [
                ['value' => '50', 'label' => 'Bouclé'], ['value' => '51', 'label' => 'Linen'], ['value' => '52', 'label' => 'Velvet'],
            ]],
            ['id' => 150, 'code' => 'style', 'label' => 'Style', 'options' => [
                ['value' => '39', 'label' => 'Modern'], ['value' => '92', 'label' => 'Nordic'],
            ]],
            ['id' => 93, 'code' => 'color', 'label' => 'Colour', 'options' => [['value' => '5', 'label' => 'Red']]],
        ];
    }

    /** @param array<int, array<string, string>> $children values by child ID */
    private function expansion(array $children, int $set = self::SET): ConfigurableExpansion
    {
        $this->children = $children;
        $items = [];
        foreach ($children as $id => $values) {
            $child = $this->createStub(Product::class);
            $child->method('getAttributeSetId')->willReturn($set);
            $child->method('getSku')->willReturn('chair-' . $id);
            $child->method('getData')->willReturnCallback(static fn ($key) => $values[$key] ?? null);
            $items[$id] = $child;
        }
        $collection = $this->createStub(Collection::class);
        $collection->method('addIdFilter')->willReturnSelf();
        $collection->method('addAttributeToSelect')->willReturnSelf();
        $collection->method('getItems')->willReturn($items);
        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);
        return new ConfigurableExpansion(
            $factory,
            $this->createStub(SourceItemRepositoryInterface::class),
            $this->createStub(SearchCriteriaBuilder::class)
        );
    }


    /** @param array<int, int> $positions stored options: attribute ID => position */
    private function parent(array $positions): Product
    {
        $codes = [154 => 'fabric', 150 => 'style', 93 => 'color'];
        $stored = [];
        foreach ($positions as $id => $position) {
            $values = array_unique(array_filter(array_column($this->children, $codes[$id]), 'strlen'));
            $stored[$id] = [
                'id' => (string) (300 + $id), 'attribute_code' => $codes[$id], 'label' => 'Stored ' . $codes[$id],
                'position' => (string) $position, 'use_default' => '0',
                'values' => array_map(static fn ($value) => ['value_index' => $value], array_values($values)),
            ];
        }
        $type = $this->createStub(Configurable::class);
        $type->method('getChildrenIds')->willReturn([0 => array_combine(array_keys($this->children), array_keys($this->children))]);
        $type->method('getConfigurableAttributesAsArray')->willReturn($stored);
        $parent = $this->createStub(Product::class);
        $parent->method('getTypeInstance')->willReturn($type);
        $parent->method('getId')->willReturn(98);
        $parent->method('getAttributeSetId')->willReturn(self::SET);
        $parent->method('getSku')->willReturn('chair');
        return $parent;
    }
}
