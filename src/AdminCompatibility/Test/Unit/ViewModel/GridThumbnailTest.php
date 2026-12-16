<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\ViewModel;

use Hyva\AdminCompatibility\ViewModel\GridThumbnail;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Filesystem\DriverInterface;
use Magento\Framework\Image\AdapterFactory;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class GridThumbnailTest extends TestCase
{
    public function testOnlyLocalPublicRasterImagesReachTheFilesystem(): void
    {
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->expects(self::never())->method('getDirectoryWrite');
        $thumbnail = $this->thumbnail($filesystem);
        foreach ([
            'https://elsewhere.test/media/logo.png', '//elsewhere.test/media/logo.jpg',
            '/media/%2e%2e/secret.png', '/media/customer/portrait.jpg', '/media/dir%5cfile.png',
            '/media/custom_options/file.jpg', '/media/logo.svg', '/static/image.jpg',
        ] as $url) {
            self::assertSame($url, $thumbnail->url($url));
        }
    }

    public function testReusesCachedThumbnailsUntilTheSourceChanges(): void
    {
        $driver = $this->createStub(DriverInterface::class);
        $driver->method('getRealPath')->willReturnArgument(0);
        $driver->method('isFile')->willReturn(true);
        $stat = ['size' => 12345, 'mtime' => 1];
        $driver->method('stat')->willReturn($stat, $stat, ['mtime' => 2] + $stat);
        $media = $this->createMock(WriteInterface::class);
        $media->expects(self::never())->method('readFile');
        $media->method('getAbsolutePath')->willReturnCallback(static fn ($path = '') => '/media/' . $path);
        $media->method('getDriver')->willReturn($driver);
        $media->method('isFile')->willReturn(true);
        $filesystem = $this->createStub(Filesystem::class);
        $filesystem->method('getDirectoryWrite')->willReturn($media);
        $thumbnail = $this->thumbnail($filesystem);
        $url = $thumbnail->url('https://store.test/media/photos/one+two.jpg');
        self::assertStringStartsWith('https://store.test/media/hyva-admin/grid/', $url);
        self::assertSame($url, $thumbnail->url('/media/photos/one%2Btwo.jpg'));
        self::assertNotSame($url, $thumbnail->url('/media/photos/one+two.jpg'));
    }

    private function thumbnail(Filesystem $filesystem): GridThumbnail
    {
        $store = $this->createStub(Store::class);
        $store->method('getBaseUrl')->willReturn('https://store.test/media/');
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $images = $this->createMock(AdapterFactory::class);
        $images->expects(self::never())->method('create');
        return new GridThumbnail($stores, $filesystem, $images);
    }
}
