<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Product;

use Hyva\AdminCompatibility\Model\Product\StructuralEditRevision;
use Magento\Catalog\Model\Product;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StructuralEditRevisionTest extends TestCase
{
    #[DataProvider('changes')]
    public function testDetectsChangesToReplayedProductData(array $before, array $after): void
    {
        self::assertNotSame($this->fingerprint($before), $this->fingerprint($after));
    }

    public static function changes(): array
    {
        $variation = ['id' => 15, 'status' => 1, 'qty' => 5];
        return [
            'stock changed in a second tab' => [
                ['product' => ['stock_data' => ['qty' => 7]]], ['product' => ['stock_data' => ['qty' => 8]]],
            ],
            'source reassigned' => [
                ['sources' => ['assigned_sources' => [['source_code' => 'berlin', 'quantity' => 3]]]],
                ['sources' => ['assigned_sources' => [['source_code' => 'paris', 'quantity' => 3]]]],
            ],
            'configurable child disabled' => [
                ['configurable-matrix' => [$variation]], ['configurable-matrix' => [['status' => 0] + $variation]],
            ],
            'grouped child quantity changed' => [
                ['links' => ['associated' => [['id' => 4, 'qty' => 3]]]],
                ['links' => ['associated' => [['id' => 4, 'qty' => 5]]]],
            ],
            'gallery label changed' => [
                ['product' => ['media_gallery' => ['images' => [['label' => 'Front']]]]],
                ['product' => ['media_gallery' => ['images' => [['label' => 'Back']]]]],
            ],
            'bundle selection changed' => [
                ['bundle_options' => ['bundle_options' => [['selection_qty' => 1]]]],
                ['bundle_options' => ['bundle_options' => [['selection_qty' => 2]]]],
            ],
            'downloadable link removed' => [['downloadable' => ['link' => [['link_id' => 7]]]], []],
            'fixed tax removed' => [['product' => ['environmental_fee' => [['value' => 2]]]], []],
        ];
    }

    public function testDetectsAssignmentAndStoredTypeOrAttributeSetChanges(): void
    {
        $before = $this->fingerprint([], ['product[website_ids][1]' => '1']);
        self::assertNotSame($before, $this->fingerprint([], ['product[website_ids][2]' => '2']));
        self::assertNotSame($this->fingerprint([]), $this->fingerprint([], [], 'virtual'));
        self::assertNotSame($this->fingerprint([]), $this->fingerprint([], [], 'simple', 7));
    }

    public function testScalarAndDisplayOnlyChangesLeaveTheDigestIntact(): void
    {
        $baseline = ['product' => ['name' => 'Original'], 'links' => ['related' => [['id' => 4, 'name' => 'A']]]];
        $after = ['product' => ['name' => 'New name'], 'links' => ['related' => [['id' => 4, 'name' => 'B']]]];
        self::assertSame($this->fingerprint($baseline), $this->fingerprint($after));
    }

    private function fingerprint(array $source, array $preserved = [], string $type = 'simple', int $set = 4): string
    {
        $product = $this->createStub(Product::class);
        $product->method('getOrigData')->willReturnMap([['type_id', $type], ['attribute_set_id', $set]]);
        $product->method('getMediaAttributes')->willReturn(['image' => null]);
        return (new StructuralEditRevision())->fingerprint(
            $product,
            $source + ['product' => []],
            $preserved,
            ['environmental_fee']
        );
    }
}
