<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\Admin\Plugin;

use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Theme\Model\View\Design;

class ThemeAdminhtmlSwitcherPlugin
{
    private ScopeConfigInterface $scopeConfig;
    private RequestInterface $request;

    public function __construct(
        ScopeConfigInterface $scopeConfig,
        RequestInterface $request
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->request = $request;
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

        $activeTheme = (string) $this->scopeConfig->getValue(
            'admin/system_admin_design/active_theme',
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );

        return [$activeTheme !== '' ? $activeTheme : $themeId, $area];
    }

    private function isEditorAction(): bool
    {
        if ($this->request->getFullActionName() === 'hyva_admin_editor_index') {
            return true;
        }

        return $this->request->getRouteName() === 'hyva_admin'
            && $this->request->getControllerName() === 'editor'
            && $this->request->getActionName() === 'index';
    }
}
