<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminHyvaGrid\Test\Unit\Model;

use Hyva\AdminCompatibility\Model\Ui\LayoutPresentation;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Hyva\AdminHyvaGrid\Model\NativeGridPages;
use Hyva\AdminHyvaGrid\Model\UpstreamVersion;
use Magento\Framework\App\Cache\Type\Layout;
use Magento\Framework\Url\ScopeInterface;
use Magento\Framework\Url\ScopeResolverInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Layout\Element;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Model\Layout\Merge;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class NativeGridPagesTest extends TestCase
{
    private const ACTION = 'vendor_licence_index';
    private const GRID = '<referenceContainer name="content">'
        . '<block class="Hyva\Admin\Block\Adminhtml\HyvaGrid" name="licence-grid"/></referenceContainer>';

    private FallbackDiagnostics&MockObject $diagnostics;
    private ProcessorFactory&MockObject $updates;

    public function testRendersAPageOfUpstreamGridsNatively(): void
    {
        $pages = $this->pages(2, '<update handle="hyva_admin_grid"/><head><css src="Vendor_Licence::css/grid.css"/></head>'
            . '<body>' . self::GRID . '<referenceContainer name="before.body.end"/></body>');
        $this->diagnostics->expects(self::never())->method('record');

        self::assertSame(
            [NativeGridPages::PAGE_HANDLE_PREFIX . self::ACTION, NativeGridPages::LISTING_HANDLE],
            $pages->handles(self::ACTION, $this->theme(), $this->mergedLayout())
        );
        self::assertSame(
            '<update handle="hyva_admin_grid"/><head><css src="Vendor_Licence::css/grid.css"/></head><body>'
            . '<referenceContainer name="hyva.admin.content">'
            . '<block class="Hyva\Admin\Block\Adminhtml\HyvaGrid" name="licence-grid"/></referenceContainer></body>',
            $pages->layout(NativeGridPages::PAGE_HANDLE_PREFIX . self::ACTION, $this->theme())
        );
    }

    public function testAddsOnlyTheSharedListingToAnExistingReplacement(): void
    {
        $pages = $this->pages(2, '');
        $this->updates->expects(self::never())->method('create');
        $layout = simplexml_load_string('<layout><update handle="hyva_admin_grid"/>'
            . '<update handle="hyva_admin_replacement_content"/>'
            . str_replace('name="content"', 'name="hyva.admin.content"', self::GRID) . '</layout>');

        self::assertSame([NativeGridPages::LISTING_HANDLE], $pages->handles(self::ACTION, $this->theme(), $layout));
    }

    public function testMultipleGridsKeepTheirOwnNavigation(): void
    {
        $pages = $this->pages(2, '<update handle="hyva_admin_grid"/><body>' . self::GRID
            . str_replace('licence-grid', 'second-grid', self::GRID) . '</body>');

        self::assertSame(
            [NativeGridPages::PAGE_HANDLE_PREFIX . self::ACTION],
            $pages->handles(self::ACTION, $this->theme(), $this->mergedLayout())
        );
    }

    public function testKeepsTheOriginalPageForABlockTheNativePageCannotRun(): void
    {
        $pages = $this->pages(2, '<update handle="hyva_admin_grid"/><body>' . self::GRID
            . '<referenceContainer name="before.body.end">'
            . '<block name="licence-renew-js" template="Vendor_Licence::grid/renew-js.phtml"/></referenceContainer></body>');
        $this->diagnostics->expects(self::once())->method('record')->with('grid.upstream.block', [
            'handle' => self::ACTION,
            'node' => 'block',
            'block' => 'licence-renew-js',
            'template' => 'Vendor_Licence::grid/renew-js.phtml',
            'container' => 'before.body.end',
        ]);

        self::assertSame([], $pages->handles(self::ACTION, $this->theme(), $this->mergedLayout()));
        self::assertNull($pages->layout(NativeGridPages::PAGE_HANDLE_PREFIX . self::ACTION, $this->theme()));
    }

    /**
     * @return array<string, array{0: ?int}>
     */
    public static function otherUpstreamVersions(): array
    {
        return ['upstream absent or disabled' => [null], 'upstream 1.x' => [1], 'unversioned installation' => [0]];
    }

    /**
     * @dataProvider otherUpstreamVersions
     */
    #[DataProvider('otherUpstreamVersions')]
    public function testLeavesThePageAloneWithoutUpstream2(?int $major): void
    {
        $pages = $this->pages($major, '<update handle="hyva_admin_grid"/><body>' . self::GRID . '</body>');
        $this->updates->expects(self::never())->method('create');
        $this->diagnostics->expects(self::never())->method('record');

        self::assertNull($pages->handles(self::ACTION, $this->theme(), $this->mergedLayout()));
    }

    public function testLeavesAPageThatOnlyEmbedsAGridInATab(): void
    {
        $pages = $this->pages(2, '<update handle="hyva_admin_grid"/><body><referenceBlock name="customer_form">'
            . '<block class="Hyva\Admin\Block\Adminhtml\HyvaGrid" name="licence-tab-grid"/></referenceBlock></body>');
        $this->diagnostics->expects(self::never())->method('record');

        self::assertNull($pages->handles(self::ACTION, $this->theme(), $this->mergedLayout()));
    }

    private function pages(?int $major, string $declaration): NativeGridPages
    {
        $version = $this->createMock(UpstreamVersion::class);
        $version->method('major')->willReturn($major);
        $files = simplexml_load_string(
            '<layouts xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><handle id="' . self::ACTION
            . '" layout="admin-1column">' . $declaration . '</handle></layouts>',
            Element::class
        );
        $update = $this->createMock(Merge::class);
        $update->method('getFileLayoutUpdatesXml')->willReturn($files);
        $this->updates = $this->createMock(ProcessorFactory::class);
        $this->updates->method('create')->willReturn($update);
        $cache = $this->createMock(Layout::class);
        $cache->method('load')->willReturn(false);
        $scope = $this->createMock(ScopeInterface::class);
        $scope->method('getId')->willReturn(1);
        $scopes = $this->createMock(ScopeResolverInterface::class);
        $scopes->method('getScope')->willReturn($scope);
        $this->diagnostics = $this->createMock(FallbackDiagnostics::class);

        return new NativeGridPages($version, $this->updates, $cache, $scopes, $this->diagnostics, new LayoutPresentation());
    }

    private function theme(): ThemeInterface
    {
        $theme = $this->createMock(ThemeInterface::class);
        $theme->method('getId')->willReturn(14);
        return $theme;
    }

    private function mergedLayout(): \SimpleXMLElement
    {
        return simplexml_load_string('<layout><update handle="hyva_admin_grid"/></layout>');
    }
}
