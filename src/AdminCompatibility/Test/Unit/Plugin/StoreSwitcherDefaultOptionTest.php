<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Plugin;

use Hyva\AdminCompatibility\Model\Routing\AdminGwsRole;
use Hyva\AdminCompatibility\Plugin\StoreSwitcherDefaultOption;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Backend\Block\Store\Switcher;
use PHPUnit\Framework\TestCase;

class StoreSwitcherDefaultOptionTest extends TestCase
{
    public function testALimitedRoleGetsNoDefaultScopeOnANativePage(): void
    {
        $this->assertFalse($this->plugin(hyva: true, restricted: true)->afterHasDefaultOption($this->switcher(), true));
    }

    public function testAnUnlimitedRoleKeepsTheDefaultScope(): void
    {
        $this->assertTrue($this->plugin(hyva: true, restricted: false)->afterHasDefaultOption($this->switcher(), true));
    }

    public function testMagentosOwnPagesAreLeftToMagento(): void
    {
        $this->assertTrue($this->plugin(hyva: false, restricted: true)->afterHasDefaultOption($this->switcher(), true));
    }

    public function testSettingTheOptionIsLeftAlone(): void
    {
        $plugin = $this->plugin(hyva: true, restricted: true);

        $this->assertTrue($plugin->afterHasDefaultOption($this->switcher(), true, true));
        $this->assertSame('', $plugin->afterHasDefaultOption($this->switcher(), '', ''));
    }

    private function plugin(bool $hyva, bool $restricted): StoreSwitcherDefaultOption
    {
        $theme = $this->createStub(CurrentTheme::class);
        $theme->method('isHyva')->willReturn($hyva);
        $role = $this->createStub(AdminGwsRole::class);
        $role->method('isRestricted')->willReturn($restricted);

        return new StoreSwitcherDefaultOption($role, $theme);
    }

    private function switcher(): Switcher
    {
        return $this->createStub(Switcher::class);
    }
}
