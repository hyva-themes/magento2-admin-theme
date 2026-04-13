<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Service;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Design\ThemeInterface;

class CurrentTheme
{
    private DesignInterface $design;
    private ScopeConfigInterface $scopeConfig;
    private array $hyvaAdminThemes;

    public function __construct(
        DesignInterface $design,
        ScopeConfigInterface $scopeConfig,
        array $hyvaAdminThemes = []
    )
    {
        $this->design = $design;
        $this->scopeConfig = $scopeConfig;
        $this->hyvaAdminThemes = array_values(array_filter(array_map('strval', $hyvaAdminThemes)));
    }

    public function isHyvaAdminTheme(): bool
    {
        // Check the actual runtime theme first. This respects per-request overrides made by
        // ThemeAdminhtmlSwitcherPlugin (e.g. fallback to Magento/backend for unmigrated pages).
        // The config value cannot be used here because it always holds the configured Hyva theme
        // regardless of what the plugin has set for the current request.
        $theme = $this->design->getDesignTheme();
        if ($theme instanceof ThemeInterface) {
            $themeCode = (string) $theme->getCode();
            if ($themeCode !== '') {
                return in_array($themeCode, $this->hyvaAdminThemes, true);
            }
        }

        // Theme has not been applied yet (early in the request lifecycle) — fall back to config.
        $activeTheme = (string) $this->scopeConfig->getValue(
            'admin/system_admin_design/active_theme',
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );

        return $activeTheme !== '' && in_array($activeTheme, $this->hyvaAdminThemes, true);
    }
}
