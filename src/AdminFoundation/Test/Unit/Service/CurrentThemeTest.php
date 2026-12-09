<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\Service;

use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CurrentThemeTest extends TestCase
{
    public static function requests(): array
    {
        $legacyPage = 'https://admin.test/admin/sales/order/?hyva_admin_legacy=1';
        return [
            'switched off' => [false, [], 'GET', '', '', false],
            'Hyvä page' => [true, [], 'GET', 'document', 'https://admin.test/admin/', true],
            'legacy page' => [true, [SelectTheme::LEGACY_PARAM => '1'], 'GET', 'document', '', false],
            'link from a legacy page' => [true, [], 'GET', 'document', $legacyPage, true],
            'data request from a legacy page' => [true, [], 'GET', 'empty', $legacyPage, false],
            'save from a legacy page' => [true, [], 'POST', 'document', $legacyPage, false],
            'request from another site' => [true, [], 'POST', 'document', 'https://other.test/?hyva_admin_legacy=1', true],
        ];
    }

    /** @dataProvider requests */
    #[DataProvider('requests')]
    public function testIsEnabled(
        bool $switchedOn,
        array $params,
        string $method,
        string $destination,
        string $referer,
        bool $expected
    ): void {
        $request = $this->createStub(Http::class);
        $request->method('getParam')->willReturnCallback(static fn (string $key) => $params[$key] ?? null);
        $request->method('isGet')->willReturn($method === 'GET');
        $request->method('isAjax')->willReturn(false);
        $request->method('getHttpHost')->willReturn('admin.test');
        $request->method('getHeader')->willReturnCallback(
            static fn (string $name) => ['Sec-Fetch-Dest' => $destination, 'Referer' => $referer][$name] ?? false
        );
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturn($switchedOn);

        $service = new CurrentTheme($this->createStub(DesignInterface::class), new ResetTheme(), $config, $request);

        $this->assertSame($expected, $service->isEnabled());
        $this->assertSame($switchedOn, $service->isSwitchedOn());
    }

    public function testIsHyvaFollowsTheThemeAndNeverThrows(): void
    {
        $parent = $this->createStub(ThemeInterface::class);
        $parent->method('getFullPath')->willReturn(SelectTheme::SHELL_THEME);
        $child = $this->createStub(ThemeInterface::class);
        $child->method('getFullPath')->willReturn('adminhtml/Vendor/admin');
        $child->method('getParentTheme')->willReturn($parent);
        $config = $this->createStub(ScopeConfigInterface::class);
        $request = $this->createStub(Http::class);

        $design = $this->createStub(DesignInterface::class);
        $design->method('getDesignTheme')->willReturn($child);
        $this->assertTrue((new CurrentTheme($design, new ResetTheme(), $config, $request))->isHyva());

        $broken = $this->createStub(DesignInterface::class);
        $broken->method('getDesignTheme')->willThrowException(new \RuntimeException());
        $this->assertFalse((new CurrentTheme($broken, new ResetTheme(), $config, $request))->isHyva());
    }
}
