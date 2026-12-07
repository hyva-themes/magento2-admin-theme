<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\Model\Layout;

use Hyva\AdminFoundation\Model\Layout\HyvaHandles;
use Hyva\AdminFoundation\Model\Layout\LayoutDeclarations;
use Magento\Framework\App\Cache\Type\Layout;
use Magento\Framework\Url\ScopeInterface;
use Magento\Framework\Url\ScopeResolverInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Model\Layout\Merge;
use PHPUnit\Framework\MockObject\Rule\InvocationOrder;
use PHPUnit\Framework\TestCase;

class LayoutDeclarationsTest extends TestCase
{
    private const XML = '<layouts>'
        . '<handle id="catalog_product_new" layout="admin-2columns-left"/>'
        . '<handle id="catalog_product_new" layout="admin-1column"/>'
        . '<handle id="sales_order_view"/>'
        . '<handle id="hyva_catalog_product_new"><update handle="' . HyvaHandles::REPLACEMENT_CONTENT . '"/></handle>'
        . '<handle id="hyva_sales_order_view"><update handle="hyva_default"/></handle>'
        . '</layouts>';

    public function testMissReadsLayoutFilesOnceAndCachesPerThemeAndScope(): void
    {
        $cache = $this->createMock(Layout::class);
        $cache->expects(self::once())->method('load')->with('HYVA_ADMIN_LAYOUT_DECLARATIONS_7_3')->willReturn(false);
        $saved = null;
        $cache->expects(self::once())->method('save')
            ->willReturnCallback(static function (string $data, string $key) use (&$saved): bool {
                $saved = [$key, $data];
                return true;
            });
        $update = $this->update(self::once());
        $declarations = new LayoutDeclarations($cache, $this->scopes(3));

        self::assertSame(['catalog_product_new' => ['admin-2columns-left', 'admin-1column']], $declarations->pageLayouts($update));
        self::assertSame(['hyva_catalog_product_new'], $declarations->replacementHandles($update));
        self::assertSame('HYVA_ADMIN_LAYOUT_DECLARATIONS_7_3', $saved[0]);

        $cached = $this->createStub(Layout::class);
        $cached->method('load')->willReturn($saved[1]);
        $fromCache = new LayoutDeclarations($cached, $this->scopes(3));
        $update = $this->update(self::never());

        self::assertSame($declarations->pageLayouts($update), $fromCache->pageLayouts($update));
        self::assertSame(['hyva_catalog_product_new'], $fromCache->replacementHandles($update));
    }

    private function update(InvocationOrder $reads): Merge
    {
        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getId')->willReturn(7);
        $update = $this->getMockBuilder(Merge::class)
            ->disableOriginalConstructor()->onlyMethods(['getTheme', 'getFileLayoutUpdatesXml'])->getMock();
        $update->method('getTheme')->willReturn($theme);
        $update->expects($reads)->method('getFileLayoutUpdatesXml')->willReturn(simplexml_load_string(self::XML));

        return $update;
    }

    private function scopes(int $id): ScopeResolverInterface
    {
        $scope = $this->createStub(ScopeInterface::class);
        $scope->method('getId')->willReturn($id);
        $scopes = $this->createStub(ScopeResolverInterface::class);
        $scopes->method('getScope')->willReturn($scope);

        return $scopes;
    }
}
