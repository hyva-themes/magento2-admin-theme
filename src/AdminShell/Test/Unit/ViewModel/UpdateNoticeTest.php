<?php
declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\ViewModel;

use Hyva\AdminShell\ViewModel\UpdateNotice;
use Magento\Backend\Model\VersionCheck\VersionComparisonInterface;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\TestCase;

class UpdateNoticeTest extends TestCase
{
    private const URL = 'https://example.com/releases';

    public function testCachedVerdictSkipsVersionComparison(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('load')->willReturn('{"latest":"4.1.0"}');
        $cache->expects(self::never())->method('save');
        $objects = $this->createMock(ObjectManagerInterface::class);
        $objects->expects(self::never())->method('get');

        $notice = $this->notice($cache, $objects)->getNotice();

        self::assertSame(['version' => '4.1.0', 'url' => self::URL], $notice);
    }

    public function testCachedNoUpdateIsNotAMiss(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('load')->willReturn('{"latest":""}');
        $cache->expects(self::never())->method('save');
        $objects = $this->createMock(ObjectManagerInterface::class);
        $objects->expects(self::never())->method('get');

        self::assertNull($this->notice($cache, $objects)->getNotice());
    }

    public function testMissAsksVersionComparisonAndCachesPerInstalledVersion(): void
    {
        $this->requireVersionCheck();
        $comparison = $this->createStub(VersionComparisonInterface::class);
        $comparison->method('isUpdateAvailable')->willReturn(true);
        $comparison->method('getLatestVersion')->willReturn('4.1.0');
        $objects = $this->createMock(ObjectManagerInterface::class);
        $objects->expects(self::once())->method('get')
            ->with(VersionComparisonInterface::class)->willReturn($comparison);
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('load')->willReturn(false);
        $cache->expects(self::once())->method('save')
            ->with('{"latest":"4.1.0"}', 'hyva_admin_update_notice_' . hash('sha256', '4.0.0'), [], self::greaterThan(0));

        $notice = $this->notice($cache, $objects)->getNotice();

        self::assertSame(['version' => '4.1.0', 'url' => self::URL], $notice);
    }

    public function testMissWithoutUpdateCachesEmptyVerdict(): void
    {
        $this->requireVersionCheck();
        $comparison = $this->createStub(VersionComparisonInterface::class);
        $comparison->method('isUpdateAvailable')->willReturn(false);
        $objects = $this->createStub(ObjectManagerInterface::class);
        $objects->method('get')->willReturn($comparison);
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('load')->willReturn(false);
        $cache->expects(self::once())->method('save')->with('{"latest":""}', self::anything());

        self::assertNull($this->notice($cache, $objects)->getNotice());
    }

    public function testEditionWithoutVersionCheckCachesEmptyVerdict(): void
    {
        if (interface_exists(VersionComparisonInterface::class)) {
            self::markTestSkipped('Mage-OS has a version check: covered by the tests above.');
        }
        // Magento Open Source and Adobe Commerce have no Magento_Backend version check.
        $objects = $this->createMock(ObjectManagerInterface::class);
        $objects->expects(self::never())->method('get');
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('load')->willReturn(false);
        $cache->expects(self::once())->method('save')->with('{"latest":""}', self::anything());

        self::assertNull($this->notice($cache, $objects)->getNotice());
    }

    public function testDisabledVersionCheckShowsNothing(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->expects(self::never())->method('load');
        $objects = $this->createMock(ObjectManagerInterface::class);
        $objects->expects(self::never())->method('get');

        self::assertNull($this->notice($cache, $objects, false)->getNotice());
    }

    private function requireVersionCheck(): void
    {
        if (!interface_exists(VersionComparisonInterface::class)) {
            self::markTestSkipped('The version check is part of Mage-OS only.');
        }
    }

    private function notice(CacheInterface $cache, ObjectManagerInterface $objects, bool $enabled = true): UpdateNotice
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturn($enabled);
        $config->method('getValue')->willReturn(self::URL);
        $product = $this->createStub(ProductMetadataInterface::class);
        $product->method('getVersion')->willReturn('4.0.0');

        return new UpdateNotice($cache, $config, $product, $objects);
    }
}
