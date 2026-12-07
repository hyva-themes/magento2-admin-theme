<?php

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\ViewModel;

use Hyva\AdminCompatibility\ViewModel\MediaPicker;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Module\Manager;
use Magento\MediaContentApi\Model\Config;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class MediaPickerTest extends TestCase
{
    private function picker(bool $gallery, array $denied = []): MediaPicker
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(static fn (string $resource): bool => !in_array($resource, $denied, true));
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturn(true);
        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willReturn($gallery);
        $store = $this->createStub(Store::class);
        $store->method('getBaseUrl')->willReturn('https://example.test/media/');
        $store->method('getId')->willReturn(0);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $urls = $this->createStub(UrlInterface::class);
        $urls->method('getUrl')->willReturnCallback(static fn (string $route): string => 'https://example.test/admin/' . $route);

        return new MediaPicker($authorization, $modules, $config, $stores, $urls);
    }

    public function testGalleryConfigIncludesTheMediaBaseForPreviews(): void
    {
        $config = $this->picker(true)->getConfig();

        self::assertArrayNotHasKey('filesystem', $config);
        self::assertSame('https://example.test/media/', $config['mediaUrl']);
        self::assertSame('https://example.test/admin/mui/index/render', $config['listingUrl']);
        self::assertSame('https://example.test/admin/media_gallery/directories/getTree', $config['directoryUrl']);
    }

    public function testMediaStorageConfigIncludesTheMediaBaseForPreviews(): void
    {
        $config = $this->picker(false)->getConfig();

        self::assertTrue($config['filesystem']);
        self::assertSame('https://example.test/media/', $config['mediaUrl']);
        self::assertSame('https://example.test/admin/hyva_admin_config/media/files', $config['listingUrl']);
    }

    public function testNoPickerWithoutInsertPermission(): void
    {
        self::assertNull($this->picker(true, ['Magento_MediaGalleryUiApi::insert_assets'])->getConfig());
        self::assertNull($this->picker(false, ['Magento_Cms::media_gallery'])->getConfig());
    }
}
