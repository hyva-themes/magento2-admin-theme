<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Product;

use Hyva\AdminCompatibility\Model\Product\AdvancedInventoryDraft;
use Hyva\AdminCompatibility\Model\Product\BundleDraft;
use Hyva\AdminCompatibility\Model\Product\ConfigurableDraft;
use Hyva\AdminCompatibility\Model\Product\CustomOptionDraft;
use Hyva\AdminCompatibility\Model\Product\DefaultGalleryDraft;
use Hyva\AdminCompatibility\Model\Product\DownloadableDraft;
use Hyva\AdminCompatibility\Model\Product\FormFields;
use Hyva\AdminCompatibility\Model\Product\GalleryRemoval;
use Hyva\AdminCompatibility\Model\Product\PreservedData;
use Hyva\AdminCompatibility\Model\Product\RejectedSave;
use Hyva\AdminCompatibility\Model\Product\RelationshipDraft;
use Hyva\AdminCompatibility\Model\Product\ScopedBundleTitles;
use Hyva\AdminCompatibility\Model\Product\ScopedDownloadable;
use Hyva\AdminCompatibility\Model\Product\ScopedGallery;
use Hyva\AdminCompatibility\Model\Product\ScopedSaveToken;
use Hyva\AdminCompatibility\Model\Product\ScopedTierPriceEdit;
use Hyva\AdminCompatibility\Model\Product\Translator\AdvancedPricing;
use Hyva\AdminCompatibility\Model\Product\Translator\FixedProductTax;
use Magento\Catalog\Model\Product;
use Magento\Framework\Serialize\Serializer\Serialize;
use PHPUnit\Framework\TestCase;

/**
 * Magento adds a product's images (stripped of saved rows) and its image roles to the draft of every rejected save,
 * also when the gallery was not touched.
 */
class RejectedSaveGalleryTest extends TestCase
{
    private const ROLES = [
        'image' => '/a/b/main.jpg', 'small_image' => '/a/b/small.jpg', 'thumbnail' => '/a/b/small.jpg', 'swatch_image' => null,
    ];

    public function testUnchangedGalleryRetainedByMagentoIsNotAnEdit(): void
    {
        $draft = ['product' => ['name' => 'Edited', 'media_gallery' => ['images' => [], 'values' => []]] + self::ROLES];

        self::assertTrue($this->drop($draft));
        self::assertSame(['name' => 'Edited'], $draft['product']);
    }

    public function testARoleThatDiffersFromTheSavedProductIsKept(): void
    {
        $draft = ['product' => ['media_gallery' => ['images' => []], 'image' => '/a/b/other.jpg']];

        self::assertFalse($this->drop($draft));
    }

    public function testImagesThatWereNotStrippedAreNotDropped(): void
    {
        $draft = ['product' => ['media_gallery' => ['images' => [['file' => '/new.jpg', 'new_file' => '/new.jpg']]]]];

        self::assertFalse($this->drop($draft));
    }

    public function testAChangedGalleryIsLeftToItsOwnDraft(): void
    {
        $draft = [
            DefaultGalleryDraft::TOKEN => 'token',
            'product' => ['media_gallery' => ['images' => []]] + self::ROLES,
        ];

        self::assertTrue($this->drop($draft));
        self::assertArrayHasKey('media_gallery', $draft['product']);
    }

    public function testAHiddenRoleKeepsTheValueTheFormPosts(): void
    {
        $draft = ['product' => ['media_gallery' => ['images' => []]] + self::ROLES];

        self::assertTrue($this->drop($draft, ['product[thumbnail]' => '/a/b/small.jpg']));
        self::assertSame(['thumbnail' => '/a/b/small.jpg'], $draft['product']);
    }

    private function drop(array &$draft, array $hidden = []): bool
    {
        $product = $this->createStub(Product::class);
        $product->method('getData')->willReturnCallback(static fn (string $key): mixed => self::ROLES[$key] ?? null);
        $gallery = new DefaultGalleryDraft(
            $this->createStub(PreservedData::class),
            $this->createStub(ScopedSaveToken::class),
            $this->createStub(GalleryRemoval::class),
            new Serialize()
        );
        $rejected = new RejectedSave(
            $this->createStub(ScopedSaveToken::class),
            $this->createStub(RelationshipDraft::class),
            $this->createStub(AdvancedPricing::class),
            $this->createStub(CustomOptionDraft::class),
            $this->createStub(BundleDraft::class),
            $this->createStub(DownloadableDraft::class),
            $this->createStub(ConfigurableDraft::class),
            $this->createStub(ScopedGallery::class),
            $gallery,
            $this->createStub(ScopedTierPriceEdit::class),
            $this->createStub(AdvancedInventoryDraft::class),
            new Serialize(),
            $this->createStub(ScopedBundleTitles::class),
            $this->createStub(ScopedDownloadable::class),
            $this->createStub(FixedProductTax::class),
            $this->createStub(FormFields::class)
        );
        $method = new \ReflectionMethod($rejected, 'dropRetainedMedia');
        $method->setAccessible(true);

        return $method->invokeArgs($rejected, [$product, ['hidden' => $hidden], &$draft]);
    }
}
