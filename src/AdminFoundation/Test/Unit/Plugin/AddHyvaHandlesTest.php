<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\Plugin;

use Hyva\AdminFoundation\Model\Layout\HyvaHandles;
use Hyva\AdminFoundation\Model\Layout\LayoutDeclarations;
use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Model\Routing\RouteRegistry;
use Hyva\AdminFoundation\Plugin\AddHyvaHandles;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Framework\App\Cache\Type\Layout;
use Magento\Framework\App\Request\Http;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Url\ScopeInterface;
use Magento\Framework\Url\ScopeResolverInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Model\Layout\Merge;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AddHyvaHandlesTest extends TestCase
{
    public static function pages(): array
    {
        $action = 'hyva_example_index';
        $page = ['default', $action, 'vendor_toolbar', 'replacement'];
        return [
            'replacement removes original action and supplemental handles' => [
                $page, true, false, ['default', 'hyva_default', 'hyva_admin_replacement_content', 'replacement',
                    'hyva_' . $action, 'hyva_vendor_toolbar', 'hyva_replacement'],
            ],
            'declared replacement keeps its native grid controls and drops the stock page' => [
                ['default', $action, 'stock_toolbar', 'hyva_admin_replacement_content', 'hyva_admin_discovered_grid'],
                true, false, ['default', 'hyva_admin_replacement_content', 'hyva_admin_discovered_grid',
                    'hyva_default', 'hyva_' . $action],
            ],
            'a rejected native form retains its original controls in the compatibility shell' => [
                ['default', $action, HyvaHandles::COMPATIBILITY_SHELL],
                false, false, ['default', $action, HyvaHandles::COMPATIBILITY_SHELL, 'hyva_default'],
            ],
            'original Magento request' => [$page, true, true, $page],
            'legacy theme' => [$page, false, false, $page],
            'secondary layout on the same request' => [
                ['widget_fragment', 'replacement'], true, false,
                ['widget_fragment', 'replacement', 'hyva_widget_fragment', 'hyva_replacement'],
            ],
            'native page without a selected replacement' => [
                ['default', $action], true, false, ['default', $action, 'hyva_default', 'hyva_' . $action],
            ],
        ];
    }

    /** @dataProvider pages */
    #[DataProvider('pages')]
    public function testPageHandles(array $handles, bool $native, bool $legacy, array $expected): void
    {
        $action = 'hyva_example_index';
        $request = $this->createStub(Http::class);
        $request->method('getParam')->willReturn($legacy ? '1' : null);
        $request->method('getFullActionName')->willReturn($action);
        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getFullPath')->willReturn($native ? SelectTheme::SHELL_THEME : 'adminhtml/Magento/backend');
        $merge = $this->getMockBuilder(Merge::class)
            ->disableOriginalConstructor()->onlyMethods(['getTheme', 'getFileLayoutUpdatesXml'])->getMock();
        $merge->expects($legacy ? self::never() : self::atLeastOnce())->method('getTheme')->willReturn($theme);
        $merge->method('getFileLayoutUpdatesXml')->willReturn(simplexml_load_string(
            '<layouts><handle id="hyva_' . $action . '"><update handle="' . HyvaHandles::REPLACEMENT_CONTENT
            . '"/></handle></layouts>'
        ));
        $merge->addHandle($handles);
        $registry = new RouteRegistry($this->createStub(ObjectManagerInterface::class), [
            $action => ['replacementLayout' => 'replacement'],
        ]);

        $scopes = $this->createStub(ScopeResolverInterface::class);
        $scopes->method('getScope')->willReturn($this->createStub(ScopeInterface::class));
        $declarations = new LayoutDeclarations($this->createStub(Layout::class), $scopes);

        (new AddHyvaHandles($request, new ResetTheme(), new HyvaHandles(), $registry, $declarations))->beforeLoad($merge);

        self::assertSame($expected, $merge->getHandles());
    }
}
