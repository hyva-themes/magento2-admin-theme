<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Plugin;

use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Theme\Model\View\Design;

class ThemeAdminhtmlSwitcherPlugin
{
    private ScopeConfigInterface $scopeConfig;
    private RequestInterface $request;
    private AuthSession $authSession;
    private array $fallbackRoutes;
    private array $forcedLegacyRoutes;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param RequestInterface $request
     * @param AuthSession $authSession
     * @param string[] $fallbackRoutes Full action names that should fall back to the legacy
     *                                 `Magento/backend` theme ONLY while the authenticated
     *                                 admin is in a feature still being ported.
     * @param string[] $forcedLegacyRoutes Full action names whose controllers ALWAYS render
     *                                    under the legacy `Magento/backend` theme regardless
     *                                    of admin authentication state. Iframed-widget
     *                                    controllers (CMS WYSIWYG, media gallery, pagebuilder,
     *                                    configurable variations wizard, custom options,
     *                                    downloadable links, bundle items) register here so
     *                                    the parent Hyvä page can embed them as iframes that
     *                                    reuse vendor admin JS. Downstream modules extend the
     *                                    list via:
     *
     *                                    <type name="Hyva\AdminThemeNext\Plugin\ThemeAdminhtmlSwitcherPlugin">
     *                                        <arguments>
     *                                            <argument name="forcedLegacyRoutes" xsi:type="array">
     *                                                <item name="my_module_widget_index"
     *                                                      xsi:type="string">my_module_widget_index</item>
     *                                            </argument>
     *                                        </arguments>
     *                                    </type>
     */
    public function __construct(
        ScopeConfigInterface $scopeConfig,
        RequestInterface $request,
        AuthSession $authSession,
        array $fallbackRoutes = [],
        array $forcedLegacyRoutes = []
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->request = $request;
        $this->authSession = $authSession;
        $this->fallbackRoutes = $fallbackRoutes;
        $this->forcedLegacyRoutes = $forcedLegacyRoutes;
    }

    public function beforeSetDesignTheme(Design $subject, $themeId = null, $area = null): array
    {
        if ($area !== null && $area !== Area::AREA_ADMINHTML) {
            return [$themeId, $area];
        }

        if ($subject->getArea() !== Area::AREA_ADMINHTML) {
            return [$themeId, $area];
        }

        if ($this->isForcedLegacyRoute()) {
            return ['Magento/backend', Area::AREA_ADMINHTML];
        }

        if (!$this->isAuthenticatedAdmin()) {
            return ['Magento/backend', Area::AREA_ADMINHTML];
        }

        if (in_array($this->request->getFullActionName(), $this->fallbackRoutes, true)) {
            return ['Magento/backend', Area::AREA_ADMINHTML];
        }

        $activeTheme = (string) $this->scopeConfig->getValue(
            'admin/system_admin_design/active_theme',
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );

        return [$activeTheme !== '' ? $activeTheme : $themeId, $area];
    }

    /**
     * True when the current request maps to a controller that has opted in
     * to render under the legacy `Magento/backend` theme via the
     * `forcedLegacyRoutes` DI argument (iframed-widget pattern).
     */
    private function isForcedLegacyRoute(): bool
    {
        return in_array($this->request->getFullActionName(), $this->forcedLegacyRoutes, true);
    }

    private function isAuthenticatedAdmin(): bool
    {
        $user = $this->authSession->getUser();
        return $user !== null && (int)$user->getId() > 0;
    }
}
