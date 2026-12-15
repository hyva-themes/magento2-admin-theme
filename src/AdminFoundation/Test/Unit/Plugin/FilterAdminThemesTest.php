<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\Plugin;

use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Plugin\FilterAdminThemes;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Framework\View\Design\ThemeInterface;
use PHPUnit\Framework\TestCase;

/**
 * Admin Design lists the themes for the original admin only: Hyvä Admin themes are chosen in the Hyvä Admin group.
 */
class FilterAdminThemesTest extends TestCase
{
    private const OPTIONS = [
        'Agency Admin' => ['label' => 'Agency Admin (Agency/admin)', 'value' => 'Agency/admin'],
        'Hyvä Admin' => ['label' => 'Hyvä Admin (Hyva/admin)', 'value' => 'Hyva/admin'],
        'Hyvä Admin Base' => ['label' => 'Hyvä Admin Base (Hyva/admin-reset)', 'value' => 'Hyva/admin-reset'],
        'Hyvä Commerce' => ['label' => 'Hyvä Commerce (Hyva/commerce)', 'value' => 'Hyva/commerce'],
        'Magento Default' => ['label' => 'Magento Default (Magento/backend)', 'value' => 'Magento/backend'],
        'Mage-OS' => ['label' => 'Mage-OS (MageOS/m137-admin-theme)', 'value' => 'MageOS/m137-admin-theme'],
    ];

    public function testHyvaAdminThemesAndTheirChildrenAreRemovedAndOthersKeptInOrder(): void
    {
        $options = $this->plugin('Magento/backend')->afterToOptionArray(new \stdClass(), self::OPTIONS);

        $this->assertSame(['Hyvä Commerce', 'Magento Default', 'Mage-OS'], array_keys($options));
        $this->assertSame(self::OPTIONS['Hyvä Commerce'], $options['Hyvä Commerce']);
    }

    public function testAStoredHyvaThemeKeepsItsOptionSoTheSelectShowsIt(): void
    {
        $options = $this->plugin('Agency/admin')->afterToOptionArray(new \stdClass(), self::OPTIONS);

        $this->assertSame(['Agency Admin', 'Hyvä Commerce', 'Magento Default', 'Mage-OS'], array_keys($options));
    }

    public function testUnexpectedOptionsArePassedThrough(): void
    {
        $plugin = $this->plugin(null);

        $this->assertNull($plugin->afterToOptionArray(new \stdClass(), null));
        $this->assertSame(['plain', ['value' => null]], $plugin->afterToOptionArray(new \stdClass(), ['plain', ['value' => null]]));
    }

    private function plugin(?string $stored): FilterAdminThemes
    {
        $backend = $this->theme('adminhtml/Magento/backend', null);
        $reset = $this->theme('adminhtml/Hyva/admin-reset', $backend);
        $shell = $this->theme('adminhtml/Hyva/admin', $reset);
        $mageOs = $this->theme('adminhtml/MageOS/m137-admin-theme', $backend);
        // Named like a Hyvä theme, but a child of the Mage-OS theme: kept.
        $commerce = $this->theme('adminhtml/Hyva/commerce', $mageOs);
        // Named like any agency theme, but a grandchild of Hyva/admin-reset: removed.
        $agency = $this->theme('adminhtml/Agency/admin', $shell);
        $themes = [];
        foreach ([$backend, $reset, $shell, $mageOs, $commerce, $agency] as $theme) {
            $themes[$theme->getFullPath()] = $theme;
        }

        $provider = $this->createStub(ThemeProviderInterface::class);
        $provider->method('getThemeByFullPath')->willReturnCallback(
            fn (string $path) => $themes[$path] ?? $this->createStub(ThemeInterface::class)
        );
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnCallback(
            static fn (string $path) => $path === FilterAdminThemes::XML_PATH_ACTIVE_THEME ? $stored : null
        );

        return new FilterAdminThemes($provider, new ResetTheme(), $config);
    }

    private function theme(string $path, ?ThemeInterface $parent): ThemeInterface
    {
        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getId')->willReturn('1');
        $theme->method('getFullPath')->willReturn($path);
        $theme->method('getParentTheme')->willReturn($parent);

        return $theme;
    }
}
