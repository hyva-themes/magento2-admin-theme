<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminHyvaGrid\Test\Unit\Observer;

use Hyva\Admin\Block\Adminhtml\HyvaGrid;
use Hyva\AdminHyvaGrid\Model\GridSource;
use Hyva\AdminHyvaGrid\Model\UpstreamVersion;
use Hyva\AdminHyvaGrid\Observer\GridAssets;
use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Magento\Framework\View\Asset\AssetInterface;
use Magento\Framework\View\Asset\GroupedCollection;
use Magento\Framework\View\Layout;
use Magento\Framework\View\Page\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class GridAssetsTest extends TestCase
{
    private const UPSTREAM_STYLES = 'Hyva_Admin::css/styles.css';
    private const LAYERED_STYLES = 'Hyva_AdminHyvaGrid::css/upstream-styles.css';
    private const GRID_STYLES = 'Hyva_AdminHyvaGrid::css/grid.css';

    public function testKeepsTheAuthorisingGridAroundTheSharedListingAndSkipsUpstreamAssets(): void
    {
        if (!class_exists(HyvaGrid::class)) {
            self::markTestSkipped('Requires Hyvä Admin');
        }
        $source = $this->createMock(GridSource::class);
        $listing = new DataObject(['view_model' => $source]);
        $grid = $this->createMock(HyvaGrid::class);
        $grid->method('getNameInLayout')->willReturn('record-grid');
        $source->expects(self::once())->method('supports')->with($grid)->willReturn(true);
        $grid->expects(self::once())->method('setTemplate')->with('Hyva_AdminHyvaGrid::listing.phtml');
        $layout = $this->createMock(Layout::class);
        $layout->method('getBlock')->willReturnMap([
            ['hyva.admin.assets', new DataObject()],
            ['hyva.admin.grid', $listing],
        ]);
        $layout->method('getChildBlocks')->willReturn([$grid, $listing]);
        $layout->expects(self::once())->method('setChild')->with('record-grid', 'hyva.admin.grid', 'listing');
        $assets = $this->assets(true);
        $assets->expects(self::once())->method('remove')->with(self::UPSTREAM_STYLES);
        $page = $this->page($assets);
        $page->expects(self::never())->method('addPageAsset');

        (new GridAssets($this->version(2), $page))->execute(new Observer(['layout' => $layout]));
    }

    public function testLayersTheUpstreamStylesheetOnTheNativeShell(): void
    {
        $shell = new DataObject();
        $assets = $this->assets(true);
        $assets->expects(self::once())->method('remove')->with(self::UPSTREAM_STYLES);
        $page = $this->page($assets);
        $page->expects(self::once())->method('addPageAsset')
            ->with('Hyva_Admin::js/grid.js', ['attributes' => ['defer' => 'defer']]);

        $this->observe(2, $shell, null, $page);

        self::assertSame(
            ['upstream_grid_styles' => self::LAYERED_STYLES, 'upstream_grid' => self::GRID_STYLES],
            $shell->getData('additional_stylesheets')
        );
    }

    public function testLeavesTheUpstreamStylesheetToTheCompatibilityShellLayer(): void
    {
        $shell = new DataObject(['compatibility' => true]);
        $assets = $this->assets(true);
        $assets->expects(self::never())->method('remove');
        $page = $this->page($assets);
        $page->expects(self::once())->method('addPageAsset')
            ->with('Hyva_Admin::js/grid.js', ['attributes' => ['defer' => 'defer']]);

        $this->observe(2, $shell, null, $page);

        self::assertSame(['upstream_grid' => self::GRID_STYLES], $shell->getData('additional_stylesheets'));
    }

    public static function runtimePaths(): array
    {
        return [
            'upstream default uses the shell CSP build' => ['Hyva_Admin::js/alpine.js', null],
            'explicit grid runtime' => ['Vendor_Grid::js/alpine.js', 'Vendor_Grid::js/alpine.js'],
        ];
    }

    #[DataProvider('runtimePaths')]
    public function testUsesOneRuntime(string $upstreamRuntime, ?string $shellOverride): void
    {
        $shell = new DataObject();
        $require = new DataObject([
            'template' => 'Hyva_Admin::page/js/require_js.phtml',
            'grid_js_path' => 'Vendor_Grid::js/grid.js',
            'alpinejs_path' => $upstreamRuntime,
        ]);
        $assets = $this->assets(true);
        $assets->expects(self::once())->method('remove')->with(self::UPSTREAM_STYLES);
        $page = $this->page($assets);
        $page->expects(self::once())->method('addPageAsset')
            ->with('Vendor_Grid::js/grid.js', ['attributes' => ['defer' => 'defer']]);

        $this->observe(2, $shell, $require, $page);

        self::assertSame(
            ['upstream_grid_styles' => self::LAYERED_STYLES, 'upstream_grid' => self::GRID_STYLES],
            $shell->getData('additional_stylesheets')
        );
        self::assertSame($shellOverride, $shell->getData('alpine_runtime'));
        self::assertFalse($require->hasData('grid_js_path'));
        self::assertFalse($require->hasData('alpinejs_path'));
    }

    public function testLeavesShellPagesWithoutTheUpstreamGridAlone(): void
    {
        $shell = new DataObject();
        $assets = $this->assets(false);
        $assets->expects(self::never())->method('remove');
        $page = $this->page($assets);
        $page->expects(self::never())->method('addPageAsset');

        $this->observe(2, $shell, null, $page);

        self::assertNull($shell->getData('additional_stylesheets'));
    }

    public function testLeavesOriginalAdminAssetsAlone(): void
    {
        $layout = $this->createMock(Layout::class);
        $layout->expects(self::once())->method('getBlock')->with('hyva.admin.assets')->willReturn(false);
        $page = $this->createMock(Config::class);
        $page->expects(self::never())->method('getAssetCollection');
        $page->expects(self::never())->method('addPageAsset');

        (new GridAssets($this->version(2), $page))->execute(new Observer(['layout' => $layout]));
    }

    public static function unhandledVersions(): array
    {
        return ['1.x' => [1], 'unversioned' => [0], 'absent or disabled' => [null]];
    }

    #[DataProvider('unhandledVersions')]
    public function testLeavesOtherUpstreamVersionsAlone(?int $major): void
    {
        $layout = $this->createMock(Layout::class);
        $layout->expects(self::never())->method('getBlock');
        $page = $this->createMock(Config::class);
        $page->expects(self::never())->method('getAssetCollection');
        $page->expects(self::never())->method('addPageAsset');

        (new GridAssets($this->version($major), $page))->execute(new Observer(['layout' => $layout]));
    }

    private function observe(int $major, DataObject $shell, ?DataObject $require, Config $page): void
    {
        $layout = $this->createStub(Layout::class);
        $layout->method('getBlock')->willReturnMap([['hyva.admin.assets', $shell], ['require.js', $require ?? false]]);

        (new GridAssets($this->version($major), $page))->execute(new Observer(['layout' => $layout]));
    }

    private function version(?int $major): UpstreamVersion
    {
        $version = $this->createStub(UpstreamVersion::class);
        $version->method('major')->willReturn($major);
        return $version;
    }

    private function assets(bool $withUpstreamStyles): GroupedCollection&MockObject
    {
        $assets = $this->createMock(GroupedCollection::class);
        $assets->method('getAll')->willReturn(
            $withUpstreamStyles ? [self::UPSTREAM_STYLES => $this->createStub(AssetInterface::class)] : []
        );
        return $assets;
    }

    private function page(GroupedCollection $assets): Config&MockObject
    {
        $page = $this->createMock(Config::class);
        $page->method('getAssetCollection')->willReturn($assets);
        return $page;
    }
}
