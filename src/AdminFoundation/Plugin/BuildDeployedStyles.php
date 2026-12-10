<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Plugin;

use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Model\Style\Builder;
use Hyva\AdminFoundation\Model\Style\Registry;
use Hyva\AdminFoundation\Model\Style\ThemeSources;
use Magento\Deploy\Console\DeployStaticOptions as Options;
use Magento\Deploy\Service\DeployStaticContent;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Psr\Log\LoggerInterface;
use Throwable;

class BuildDeployedStyles
{
    public function __construct(
        private readonly DeploymentConfig $config,
        private readonly ModuleListInterface $modules,
        private readonly Builder $builder,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly ThemeProviderInterface $themes,
        private readonly ResetTheme $resetTheme,
        private readonly LoggerInterface $logger
    ) {
    }

    public function afterDeploy(DeployStaticContent $subject, mixed $result, array $options): mixed
    {
        if (!$this->modules->has(Registry::HOST) || !empty($options[Options::NO_CSS])
            || !empty($options[Options::DRY_RUN]) || !empty($options[Options::REFRESH_CONTENT_VERSION_ONLY])
            || !$this->isSelected('adminhtml', $options[Options::AREA] ?? ['all'], $options[Options::EXCLUDE_AREA] ?? [])
        ) {
            return $result;
        }
        $themes = $this->config->get('hyva_admin/styles/deploy_themes');
        if ($themes === null) {
            if (!$this->scopeConfig->isSetFlag(SelectTheme::XML_PATH_ENABLED)) {
                return $result;
            }
            $themes = [$this->selectedTheme()];
        }
        foreach (array_unique($themes) as $theme) {
            if ($this->isSelected($theme, $options[Options::THEME] ?? ['all'], $options[Options::EXCLUDE_THEME] ?? [])) {
                try {
                    $this->builder->build($theme);
                } catch (Throwable $exception) {
                    // The admin builds its stylesheet on first use instead; a style error must not fail the deployment.
                    $this->logger->error('Hyvä Admin styles were not built during deployment for ' . $theme, [
                        'exception' => $exception,
                    ]);
                }
            }
        }
        return $result;
    }

    private function selectedTheme(): string
    {
        $active = $this->scopeConfig->getValue('admin/system_admin_design/active_theme');
        if ($active) {
            $theme = is_numeric($active) ? $this->themes->getThemeById($active)
                : $this->themes->getThemeByFullPath('adminhtml/' . $active);
            if ($theme && $this->resetTheme->matches($theme, 'adminhtml/' . ThemeSources::BASE)) {
                return $theme->getThemePath();
            }
        }
        return $this->scopeConfig->getValue(SelectTheme::XML_PATH_THEME) ?: ThemeSources::BASE;
    }

    private function isSelected(string $name, array $include, array $exclude): bool
    {
        return (in_array('all', $include, true) || in_array($name, $include, true))
            && !in_array($name, $exclude, true) && !in_array('all', $exclude, true);
    }
}
