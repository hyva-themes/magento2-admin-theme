<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Service;

use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;

/**
 * Tells admin code whether the current request belongs to Hyvä Admin, so new behaviour stays out of the old admin.
 */
class CurrentTheme
{
    public function __construct(
        private readonly DesignInterface $design,
        private readonly ResetTheme $resetTheme,
        private readonly ScopeConfigInterface $config,
        private readonly RequestInterface $request
    ) {
    }

    /**
     * True when the current page is rendered by the Hyvä Admin theme (adminhtml/Hyva/admin or a child of it).
     *
     * Use it for decisions made while rendering a page. Magento's own pages shown in the compatibility shell
     * are rendered by the stock theme and return false; use isEnabled() for behaviour meant for them as well.
     * Returns false in other areas and before a theme has been selected.
     */
    public function isHyva(): bool
    {
        try {
            $theme = $this->design->getDesignTheme();
            return $theme instanceof ThemeInterface && $this->resetTheme->matches($theme, SelectTheme::SHELL_THEME);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * True when Hyvä Admin is switched on in configuration and this request did not ask for the original admin
     * with hyva_admin_legacy=1.
     *
     * Use it where the design theme says nothing: AJAX and data requests, saves, sessions and routing. It does not
     * require a logged-in administrator, because the login and password recovery pages run logged out, and
     * Magento already refuses other admin requests without a session. SelectTheme::isEnabledRequest() is the
     * logged-in, dispatched variant the theme selection uses.
     */
    public function isEnabled(): bool
    {
        return $this->config->isSetFlag(SelectTheme::XML_PATH_ENABLED)
            && !in_array($this->request->getParam(SelectTheme::LEGACY_PARAM), ['1', 1], true);
    }
}
