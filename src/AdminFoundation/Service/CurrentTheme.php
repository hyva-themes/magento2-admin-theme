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
use Magento\Framework\App\Request\Http;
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
     * True when Hyvä Admin is switched on in configuration and this request does not belong to the original admin.
     *
     * A request belongs to the original admin when it carries hyva_admin_legacy=1, or when it is not a GET page
     * navigation (an AJAX/data request, a form post or save) and was sent from a same-origin page whose address
     * carries hyva_admin_legacy=1: Magento's scripts and forms on such a page do not repeat the parameter.
     * Hyvä Admin's own frames of original pages carry the parameter too, so their requests count as original.
     * The answer is request-controlled (parameter and Referer), so never gate an authorization, validation, locking
     * or other security check on it: use isSwitchedOn() for those.
     *
     * Use it where the design theme says nothing: AJAX and data requests, saves, sessions and routing. It does not
     * require a logged-in administrator, because the login and password recovery pages run logged out, and
     * Magento already refuses other admin requests without a session. SelectTheme::isEnabledRequest() is the
     * logged-in, dispatched variant the theme selection uses.
     */
    public function isEnabled(): bool
    {
        return $this->isSwitchedOn()
            && !in_array($this->request->getParam(SelectTheme::LEGACY_PARAM), ['1', 1], true)
            && !$this->isSentFromLegacyPage();
    }

    /**
     * True when Hyvä Admin is switched on in configuration, whatever this request asked for.
     *
     * Use it for every authorization, validation, locking or data-integrity check Hyvä Admin adds: configuration is
     * not caller-controlled, so the check applies to every request while Hyvä Admin is on, original pages included.
     * Also for behaviour Hyvä Admin needs on the original Magento pages it opens itself with hyva_admin_legacy=1,
     * such as its frames.
     */
    public function isSwitchedOn(): bool
    {
        return $this->config->isSetFlag(SelectTheme::XML_PATH_ENABLED);
    }

    private function isSentFromLegacyPage(): bool
    {
        if (!$this->request instanceof Http) {
            return false;
        }
        $destination = (string) $this->request->getHeader('Sec-Fetch-Dest');
        if ($this->request->isGet() && !$this->request->isAjax()
            && in_array($destination, ['', 'document', 'iframe', 'frame'], true)
        ) {
            return false;
        }

        $referer = (string) $this->request->getHeader('Referer');
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Only the host and query of the header are read.
        $parts = $referer !== '' ? parse_url($referer) : false;
        if (!is_array($parts) || !isset($parts['host'], $parts['query'])
            || strcasecmp($parts['host'], (string) $this->request->getHttpHost(false)) !== 0
        ) {
            return false;
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Parse the referring page's query string.
        parse_str($parts['query'], $query);
        return in_array($query[SelectTheme::LEGACY_PARAM] ?? null, ['1', 1], true);
    }
}
