<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\Plugin;

use Hyva\AdminFoundation\Plugin\GuardRoutes;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Framework\App\Route\Config;
use PHPUnit\Framework\TestCase;

class GuardRoutesTest extends TestCase
{
    public function testRefusesRegisteredFrontNamesOnlyWhileSwitchedOff(): void
    {
        $modules = ['Hyva_AdminShell'];
        $config = $this->createStub(Config::class);
        foreach ([true, false] as $switchedOn) {
            $theme = $this->createStub(CurrentTheme::class);
            $theme->method('isSwitchedOn')->willReturn($switchedOn);
            $guard = new GuardRoutes($theme, ['hyva_admin_settings' => 'hyva_admin_settings']);

            $this->assertSame($switchedOn ? $modules : [], $guard->afterGetModulesByFrontName($config, $modules, 'hyva_admin_settings'));
            $this->assertSame($modules, $guard->afterGetModulesByFrontName($config, $modules, 'adminhtml'));
        }
    }
}
