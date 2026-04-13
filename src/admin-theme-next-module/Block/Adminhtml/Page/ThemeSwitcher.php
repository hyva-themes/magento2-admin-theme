<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Block\Adminhtml\Page;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Design\Theme\ThemeList;
use Magento\Framework\App\Area;

class ThemeSwitcher extends Template
{
    private const CONFIG_PATH_ACTIVE_THEME = 'admin/system_admin_design/active_theme';

    private ScopeConfigInterface $scopeConfig;
    private FormKey $formKeyProvider;
    private ThemeList $themeList;
    private AuthorizationInterface $authorization;

    public function __construct(
        Context $context,
        ScopeConfigInterface $scopeConfig,
        FormKey $formKey,
        ThemeList $themeList,
        AuthorizationInterface $authorization,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->scopeConfig = $scopeConfig;
        $this->formKeyProvider = $formKey;
        $this->themeList = $themeList;
        $this->authorization = $authorization;
    }

    public function canShow(): bool
    {
        return $this->authorization->isAllowed('Magento_Config::config');
    }

    public function getSaveUrl(): string
    {
        return (string) $this->getUrl('admin/system_config/save', ['section' => 'admin']);
    }

    public function getFormKey(): string
    {
        return $this->formKeyProvider->getFormKey();
    }

    public function getActiveTheme(): string
    {
        return (string) $this->scopeConfig->getValue(self::CONFIG_PATH_ACTIVE_THEME, ScopeConfigInterface::SCOPE_TYPE_DEFAULT);
    }

    public function getThemeOptions(): array
    {
        $this->themeList->addConstraint(ThemeList::CONSTRAINT_AREA, Area::AREA_ADMINHTML);

        $themes = [];
        foreach ($this->themeList->getItems() as $theme) {
            $path = (string) $theme->getData('theme_path');
            $title = (string) $theme->getData('theme_title');
            if ($path === 'Magento/backend') {
                $title = (string) __('Magento Default');
            }
            $themes[] = [
                'label' => sprintf('%s (%s)', $title, $path),
                'value' => $path,
            ];
        }

        usort($themes, static fn (array $a, array $b): int => strcmp((string) $a['label'], (string) $b['label']));

        return $themes;
    }
}
