<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\ViewModel;

use Hyva\AdminCompatibility\ViewModel\ProductHeader;
use Magento\Catalog\Helper\Image;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Registry;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\Website;
use PHPUnit\Framework\TestCase;

class ProductHeaderTest extends TestCase
{
    public function testStoreViewNamesAreTheWebsitesActiveViewsTheStoreManagerLists(): void
    {
        // The store manager lists only the views the admin may see (Adobe Commerce narrows it for a limited role).
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getWebsite')->willReturn($this->createStub(Website::class));
        $stores->method('getStores')->willReturn([
            $this->store(1, 'Default Store View', true),
            $this->store(2, 'Nederlands', true),
            $this->store(2, 'Closed', false),
        ]);
        $header = new ProductHeader(
            $this->createStub(Registry::class),
            $this->createStub(Image::class),
            $stores,
            $this->createStub(PriceCurrencyInterface::class),
            $this->createStub(TimezoneInterface::class)
        );

        $this->assertSame(['Nederlands'], $header->getStoreViewNames(2));
    }

    public function testAnUnknownWebsiteHasNoStoreViews(): void
    {
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getWebsite')->willThrowException(new \RuntimeException('no website'));
        $header = new ProductHeader(
            $this->createStub(Registry::class),
            $this->createStub(Image::class),
            $stores,
            $this->createStub(PriceCurrencyInterface::class),
            $this->createStub(TimezoneInterface::class)
        );

        $this->assertSame([], $header->getStoreViewNames(9));
    }

    private function store(int $websiteId, string $name, bool $active): Store
    {
        $store = $this->createStub(Store::class);
        $store->method('getWebsiteId')->willReturn($websiteId);
        $store->method('getName')->willReturn($name);
        $store->method('isActive')->willReturn($active);
        return $store;
    }
}
