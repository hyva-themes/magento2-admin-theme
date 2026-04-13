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

    public function __construct(
        ScopeConfigInterface $scopeConfig,
        RequestInterface $request,
        AuthSession $authSession,
        array $fallbackRoutes = []
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->request = $request;
        $this->authSession = $authSession;
        $this->fallbackRoutes = $fallbackRoutes;
    }

    public function beforeSetDesignTheme(Design $subject, $themeId = null, $area = null): array
    {
        if ($area !== null && $area !== Area::AREA_ADMINHTML) {
            return [$themeId, $area];
        }

        if ($subject->getArea() !== Area::AREA_ADMINHTML) {
            return [$themeId, $area];
        }

        if ($this->isEditorAction()) {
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

    private function isEditorAction(): bool
    {
        if ($this->request->getFullActionName() === 'hyva_admin_next_editor_index') {
            return true;
        }

        return $this->request->getRouteName() === 'hyva_admin_next'
            && $this->request->getControllerName() === 'editor'
            && $this->request->getActionName() === 'index';
    }

    private function isAuthenticatedAdmin(): bool
    {
        $user = $this->authSession->getUser();
        return $user !== null && (int)$user->getId() > 0;
    }
}
