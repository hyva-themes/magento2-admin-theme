<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Plugin;

use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;

/**
 * Removes Hyvä Admin themes (Hyva/admin-reset, Hyva/admin and their children) from Mage-OS's Admin Design select.
 *
 * Hyvä Admin's own configuration group is the one switch for Hyvä Admin and its theme, and a Hyvä theme chosen under
 * Admin Design never switched Hyvä Admin on, so the themes are hidden whatever the switch says. A value already stored
 * there keeps its option, so the select shows it and saving the section does not silently replace it.
 * The plugin targets MageOS\ThemeAdminhtmlSwitcher\Model\Config\Source\AdminThemeList, which only Mage-OS has.
 */
class FilterAdminThemes
{
    public const XML_PATH_ACTIVE_THEME = 'admin/system_admin_design/active_theme';

    public function __construct(
        private readonly ThemeProviderInterface $themes,
        private readonly ResetTheme $resetTheme,
        private readonly ScopeConfigInterface $config
    ) {
    }

    public function afterToOptionArray(object $subject, mixed $options): mixed
    {
        if (!is_array($options)) {
            return $options;
        }

        $stored = $this->config->getValue(self::XML_PATH_ACTIVE_THEME);
        foreach ($options as $key => $option) {
            $path = is_array($option) ? ($option['value'] ?? null) : null;
            if (is_string($path) && $path !== '' && $path !== $stored && $this->isHyvaTheme($path)) {
                unset($options[$key]);
            }
        }

        return $options;
    }

    private function isHyvaTheme(string $path): bool
    {
        $theme = $this->themes->getThemeByFullPath(Area::AREA_ADMINHTML . '/' . $path);

        // Walks the parent chain, so child themes are recognised whatever they are called.
        return $theme !== null && $theme->getId() && $this->resetTheme->matches($theme);
    }
}
