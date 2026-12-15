<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Console\Command;

use Hyva\AdminShell\Ui\Styles;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Lists the admin's named styles with their default classes and their value for an admin theme, so a theme author
 * can find what to override in hyva_admin_styles.xml.
 */
class ListStyles extends Command
{
    public function __construct(
        private readonly Styles $styles,
        private readonly State $appState
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('hyva:admin:styles:list')
            ->setAliases(['hyva:admin:styles'])
            ->setDescription('List the Hyvä Admin named styles a theme or module can override with layout XML')
            ->addArgument(
                'name',
                InputArgument::OPTIONAL,
                'A style name or alias, or a pattern with * such as "section-frame.*" or "*button*"'
            )
            ->addOption('theme', null, InputOption::VALUE_REQUIRED, 'Admin theme code, such as Acme/operations')
            ->addOption('overridden', null, InputOption::VALUE_NONE, 'Only styles the theme changes')
            ->addOption('parts', null, InputOption::VALUE_NONE, 'Include the private parts other styles are built from')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Print JSON');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        return (int) $this->appState->emulateAreaCode(
            Area::AREA_ADMINHTML,
            fn () => $this->list($input, $output)
        );
    }

    private function list(InputInterface $input, OutputInterface $output): int
    {
        $theme = (string) $input->getOption('theme');
        $styles = $theme !== '' ? $this->styles->forTheme($theme) : $this->styles->forTheme($this->styles->getThemeCode());
        $pattern = (string) $input->getArgument('name');
        $aliases = $styles->aliases();
        $byTarget = [];
        foreach ($aliases as $alias => $target) {
            $byTarget[$target][] = $alias;
        }
        if ($pattern !== '' && !str_contains($pattern, '*') && isset($aliases[$pattern])) {
            $pattern = $aliases[$pattern];
        }

        $rows = [];
        foreach ($styles->describe() as $name => $style) {
            $names = [$name, ...($byTarget[$name] ?? [])];
            if ($pattern !== '' && !array_filter($names, static fn ($candidate) => fnmatch($pattern, $candidate))) {
                continue;
            }
            $changed = $style['value'] !== $style['default'];
            if (($input->getOption('overridden') && !$changed)
                || (!$style['public'] && !$input->getOption('parts') && !isset($byTarget[$name]) && $pattern === '')
            ) {
                continue;
            }
            $rows[$name] = $style + ['aliases' => $byTarget[$name] ?? [], 'changed' => $changed];
        }

        if ($input->getOption('json')) {
            $output->writeln((string) json_encode(
                ['theme' => $styles->getThemeCode(), 'styles' => $rows, 'unknown' => $styles->unknownOverrides()],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            ));
            return self::SUCCESS;
        }

        $output->writeln(sprintf('<info>Theme %s: %d styles</info>', $styles->getThemeCode(), count($rows)));
        foreach ($rows as $name => $row) {
            $label = $name . ($row['aliases'] ? ' (' . implode(', ', $row['aliases']) . ')' : '')
                . ($row['public'] ? '' : ' [part]') . ($row['overridden'] ? ' [overridden]' : '');
            $output->writeln('');
            $output->writeln('<comment>' . $label . '</comment>  ' . $row['source']);
            $output->writeln('  default: ' . $row['default']);
            if ($row['changed']) {
                $output->writeln('  <info>theme:   ' . $row['value'] . '</info>');
            }
        }
        foreach ($styles->unknownOverrides() as $unknown) {
            $output->writeln('<error>The theme overrides an unknown style: ' . $unknown . '</error>');
        }

        return self::SUCCESS;
    }
}
