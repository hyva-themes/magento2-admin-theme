<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\ViewModel;

use Hyva\AdminCompatibility\ViewModel\ProductSections;
use PHPUnit\Framework\TestCase;

class ProductSectionsTest extends TestCase
{
    public function testMappedStockFieldsTakeTheDesignsLabelAndKeepMagentos(): void
    {
        $result = (new ProductSections())->arrange([$this->group('product-details', [
            ['scope' => 'name', 'label' => 'Product Name'],
            ['scope' => 'tax_class_id', 'label' => 'Tax Class'],
            ['scope' => 'my_attribute', 'label' => 'My Attribute'],
        ])], 'simple');

        $basics = $this->card($result, 'general', 'basics');
        self::assertSame('Product name', $basics['fields'][0]['label']);
        self::assertSame('Product Name', $basics['fields'][0]['labelOriginal']);
        self::assertSame('Tax class', $this->card($result, 'price', 'selling')['fields'][0]['label']);
        $details = $this->card($result, 'details', 'attributes')['fields'][0];
        self::assertSame('My Attribute', $details['label']);
        self::assertArrayNotHasKey('labelOriginal', $details);
    }

    public function testAModuleRelabelsOrPlacesItsFieldThroughAnArrayEntry(): void
    {
        $sections = new ProductSections([], [
            'my_attribute' => ['place' => 'seo/advanced', 'label' => 'Fabric care'],
            'other' => ['label' => 'Other words'],
        ]);
        $result = $sections->arrange([$this->group('product-details', [
            ['scope' => 'my_attribute', 'label' => 'My Attribute'],
            ['scope' => 'other', 'label' => 'Other'],
        ])], 'simple');

        $advanced = $this->card($result, 'seo', 'advanced');
        self::assertTrue($advanced['advanced']);
        self::assertSame('Fabric care', $advanced['fields'][0]['label']);
        self::assertSame('Other words', $this->card($result, 'details', 'attributes')['fields'][0]['label']);
    }

    public function testRarelyChangedSettingsFoldUnderAdvanced(): void
    {
        $result = (new ProductSections())->arrange([
            $this->group('search-engine-optimization', [
                ['scope' => 'meta_title', 'label' => 'Meta Title'],
                ['scope' => 'meta_keyword', 'label' => 'Meta Keywords'],
            ]),
            $this->group(
                'advanced_inventory_modal',
                [['scope' => 'stock_data.min_qty', 'label' => 'Out-of-Stock Threshold']]
            ),
        ], 'simple');

        self::assertFalse($this->card($result, 'seo', 'search')['advanced']);
        self::assertSame('Meta keywords', $this->card($result, 'seo', 'advanced')['fields'][0]['label']);
        $inventory = $this->card($result, 'stock', 'inventory');
        self::assertTrue($inventory['advanced']);
        self::assertSame('Out-of-stock threshold', $inventory['fields'][0]['label']);
    }

    public function testTheQuantityIsEditedInStockAndShippingAndTheStockCardJoinsItFirst(): void
    {
        $result = (new ProductSections())->arrange([$this->group('product-details', [
            ['scope' => 'quantity_and_stock_status.qty', 'label' => 'Quantity'],
            ['scope' => 'quantity_and_stock_status.is_in_stock', 'label' => 'Stock Status'],
        ])], 'simple');

        self::assertSame(
            'quantity_and_stock_status.qty',
            $this->card($result, 'stock', 'quantity')['fields'][0]['scope']
        );
        $stock = array_values(array_filter(
            $result[ProductSections::ASIDE],
            static fn (array $s): bool => $s['id'] === 'stock-status'
        ))[0];
        self::assertSame('stock', $stock['join']);
        self::assertSame('start', $stock['joinAt']);
        self::assertSame('Stock status', $stock['cards'][0]['fields'][0]['label']);
    }

    public function testAListingGroupMappedToAMenuLinkLeavesThePageUnlessItPostsSomething(): void
    {
        $listing = ['id' => 'review', 'label' => 'Product Reviews', 'fields' => [], 'template' => 'x.phtml'];
        $result = (new ProductSections())->arrange([$listing], 'simple');
        self::assertSame([], $result[ProductSections::MAIN]);
        self::assertSame('review', $result[ProductSections::LINKS][0]['id']);
        self::assertSame('Magento_Review::reviews_all', $result[ProductSections::LINKS][0]['resource']);

        $posting = $listing + ['inputCount' => 1];
        $result = (new ProductSections())->arrange([$posting], 'simple');
        self::assertSame([], $result[ProductSections::LINKS]);
        self::assertSame('review', $result[ProductSections::MAIN][0]['id']);
    }

    private function group(string $id, array $fields): array
    {
        return ['id' => $id, 'label' => $id, 'fields' => $fields];
    }

    private function card(array $result, string $section, string $card): array
    {
        foreach (array_merge($result[ProductSections::MAIN], $result[ProductSections::ASIDE]) as $candidate) {
            if ($candidate['id'] !== $section) {
                continue;
            }
            foreach ($candidate['cards'] as $found) {
                if ($found['id'] === $card) {
                    return $found;
                }
            }
        }
        self::fail("No card $section/$card");
    }
}
