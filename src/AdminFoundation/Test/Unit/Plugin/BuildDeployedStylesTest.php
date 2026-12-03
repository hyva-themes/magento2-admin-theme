<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\Plugin;

use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Model\Style\Builder;
use Hyva\AdminFoundation\Plugin\BuildDeployedStyles;
use Magento\Deploy\Console\DeployStaticOptions as Options;
use Magento\Deploy\Service\DeployStaticContent;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class BuildDeployedStylesTest extends TestCase
{
    public function testAStyleErrorDoesNotFailTheDeployment(): void
    {
        $config = $this->createStub(DeploymentConfig::class);
        $config->method('get')->willReturnMap([['hyva_admin/styles/deploy_themes', null, ['Hyva/admin', 'Vendor/child']]]);
        $modules = $this->createStub(ModuleListInterface::class);
        $modules->method('has')->willReturn(true);
        $builder = $this->createMock(Builder::class);
        $builder->expects(self::exactly(2))->method('build')
            ->willThrowException(new LocalizedException(__('Broken @apply')));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::exactly(2))->method('error');

        $plugin = new BuildDeployedStyles(
            $config,
            $modules,
            $builder,
            $this->createStub(ScopeConfigInterface::class),
            $this->createStub(ThemeProviderInterface::class),
            $this->createStub(ResetTheme::class),
            $logger
        );

        self::assertSame('done', $plugin->afterDeploy(
            $this->createStub(DeployStaticContent::class),
            'done',
            [Options::AREA => ['adminhtml'], Options::THEME => ['all']]
        ));
    }
}
