<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\Admin\Service;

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
        $activeTheme = (string) $this->scopeConfig->getValue(
            'admin/system_admin_design/active_theme',
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
        if ($activeTheme !== '') {
            return in_array($activeTheme, $this->hyvaAdminThemes, true);
        }

        $theme = $this->design->getDesignTheme();
        if (!$theme instanceof ThemeInterface) {
            return false;
        }

        $themeCode = (string) $theme->getCode();
        if ($themeCode === '') {
            return false;
        }

        return in_array($themeCode, $this->hyvaAdminThemes, true);
    }
}
