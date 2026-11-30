<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminHyvaGrid\Test\Unit\Observer;

use Hyva\AdminHyvaGrid\Model\UpstreamVersion;
use Hyva\AdminHyvaGrid\Observer\GridAssets;
use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Magento\Framework\View\Layout;
use Magento\Framework\View\Page\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GridAssetsTest extends TestCase
{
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
        $version = $this->createStub(UpstreamVersion::class);
        $version->method('major')->willReturn(2);
        $shell = new DataObject();
        $require = new DataObject([
            'template' => 'Hyva_Admin::page/js/require_js.phtml',
            'grid_js_path' => 'Vendor_Grid::js/grid.js',
            'alpinejs_path' => $upstreamRuntime,
        ]);
        $layout = $this->createStub(Layout::class);
        $layout->method('getBlock')->willReturnMap([['hyva.admin.assets', $shell], ['require.js', $require]]);
        $page = $this->createMock(Config::class);
        $page->expects(self::once())->method('addPageAsset')
            ->with('Vendor_Grid::js/grid.js', ['attributes' => ['defer' => 'defer']]);

        (new GridAssets($version, $page))->execute(new Observer(['layout' => $layout]));

        self::assertSame(['upstream_grid' => 'Hyva_AdminHyvaGrid::css/grid.css'], $shell->getData('additional_stylesheets'));
        self::assertSame($shellOverride, $shell->getData('alpine_runtime'));
        self::assertFalse($require->hasData('grid_js_path'));
        self::assertFalse($require->hasData('alpinejs_path'));
    }

    public function testLeavesOriginalAdminAssetsAlone(): void
    {
        $version = $this->createStub(UpstreamVersion::class);
        $version->method('major')->willReturn(2);
        $layout = $this->createMock(Layout::class);
        $layout->expects(self::once())->method('getBlock')->with('hyva.admin.assets')->willReturn(false);
        $page = $this->createMock(Config::class);
        $page->expects(self::never())->method('addPageAsset');

        (new GridAssets($version, $page))->execute(new Observer(['layout' => $layout]));
    }
}
