<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Console\Command;

use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Framework\View\File\CollectorInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class PrewarmLayout extends Command
{
    public function __construct(
        private readonly ThemeProviderInterface $themes,
        private readonly CollectorInterface $layoutCollector,
        private readonly CollectorInterface $pageLayoutCollector
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('hyva:admin:layout:prewarm')
            ->setDescription('Generate the Hyvä Admin layout reset files');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $theme = $this->themes->getThemeByFullPath(ResetTheme::PATH);
        if (!$theme || $theme->getFullPath() !== ResetTheme::PATH) {
            $output->writeln('<error>Install the Hyvä Admin reset theme before prewarming its layout.</error>');
            return self::FAILURE;
        }

        $this->layoutCollector->getFiles($theme, '*.xml');
        $this->pageLayoutCollector->getFiles($theme, '*.xml');
        $output->writeln('<info>Hyvä Admin layout reset files are ready.</info>');

        return self::SUCCESS;
    }
}
