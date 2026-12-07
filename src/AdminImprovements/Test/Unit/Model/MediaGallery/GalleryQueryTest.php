<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Test\Unit\Model\MediaGallery;

use Hyva\AdminImprovements\Model\MediaGallery\GalleryQuery;
use Hyva\AdminImprovements\Model\QuickSearch\StoreScope;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Cms\Api\BlockRepositoryInterface;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Cms\Model\Block;
use Magento\Cms\Model\Page;
use Magento\Framework\AuthorizationInterface;
use PHPUnit\Framework\TestCase;

class GalleryQueryTest extends TestCase
{
    private const FILTERS = [
        'product_id' => ['type' => 'remoteSelect'],
        'page_id' => ['type' => 'remoteSelect'],
        'block_id' => ['type' => 'remoteSelect'],
    ];

    private const VALUES = ['product_id' => ['1', '2'], 'page_id' => ['3', '4'], 'block_id' => ['5', '6']];

    public function testUnrestrictedAdminsSeeEveryLabel(): void
    {
        $filters = $this->query([null, null])->withSelectedOptions(self::FILTERS, self::VALUES);

        $this->assertSame(['Shirt', 'Hat'], array_column($filters['product_id']['options'], 'label'));
        $this->assertSame(['About', 'Sale'], array_column($filters['page_id']['options'], 'label'));
        $this->assertSame(['Footer', 'Banner'], array_column($filters['block_id']['options'], 'label'));
    }

    public function testRecordsOutsideTheAdminScopeShowTheirId(): void
    {
        $filters = $this->query([[1], [1]])->withSelectedOptions(self::FILTERS, self::VALUES);

        $this->assertSame(['Shirt', '2'], array_column($filters['product_id']['options'], 'label'));
        $this->assertSame(['About', '4'], array_column($filters['page_id']['options'], 'label'));
        $this->assertSame(['Footer', '6'], array_column($filters['block_id']['options'], 'label'));
    }

    public function testAdminsWithoutStoresSeeOnlyIds(): void
    {
        $filters = $this->query([[], []])->withSelectedOptions(self::FILTERS, self::VALUES);

        $this->assertSame(['1', '2'], array_column($filters['product_id']['options'], 'label'));
        $this->assertSame(['3', '4'], array_column($filters['page_id']['options'], 'label'));
    }

    private function query(array $allowed): GalleryQuery
    {
        $products = $this->createStub(ProductRepositoryInterface::class);
        $products->method('getById')->willReturnMap([
            [1, false, null, false, $this->product('Shirt', [1])],
            [2, false, null, false, $this->product('Hat', [2])],
        ]);
        $pages = $this->createStub(PageRepositoryInterface::class);
        $pages->method('getById')->willReturnMap([
            [3, $this->content(Page::class, 'About', ['0'])],
            [4, $this->content(Page::class, 'Sale', ['2'])],
        ]);
        $blocks = $this->createStub(BlockRepositoryInterface::class);
        $blocks->method('getById')->willReturnMap([
            [5, $this->content(Block::class, 'Footer', ['1', '2'])],
            [6, $this->content(Block::class, 'Banner', ['2'])],
        ]);
        $scope = $this->createStub(StoreScope::class);
        $scope->method('allowedIds')->willReturn($allowed);

        return new GalleryQuery($this->createStub(AuthorizationInterface::class), $products, $pages, $blocks, $scope);
    }

    private function product(string $name, array $websites): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('getName')->willReturn($name);
        $product->method('getWebsiteIds')->willReturn($websites);
        return $product;
    }

    private function content(string $class, string $title, array $stores): Page|Block
    {
        $content = $this->createStub($class);
        $content->method('getTitle')->willReturn($title);
        $content->method('getStores')->willReturn($stores);
        return $content;
    }
}
