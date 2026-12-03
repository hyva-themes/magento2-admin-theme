<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Console\Command;

use Hyva\AdminFoundation\Model\Style\Builder;
use Hyva\AdminFoundation\Model\Style\ThemeSources;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

class BuildStyles extends Command
{
    public function __construct(private readonly Builder $builder)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('hyva:admin:build')
            ->setAliases(['hyva:admin:styles:build'])
            ->setDescription('Build the Hyvä Admin stylesheet with the bundled PHP Tailwind compiler')
            ->addOption('theme', null, InputOption::VALUE_REQUIRED, 'Admin theme code', ThemeSources::BASE);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $started = microtime(true);
        try {
            $path = $this->builder->build((string) $input->getOption('theme'));
            $io->writeln($path);
            $io->writeln(sprintf('<info>Built in %d ms.</info>', (int) ((microtime(true) - $started) * 1000)), OutputInterface::VERBOSITY_VERBOSE);
            return self::SUCCESS;
        } catch (Throwable $exception) {
            $io->error($exception->getMessage());
            if ($output->isVerbose() && $exception->getPrevious()) {
                $io->writeln((string) $exception->getPrevious());
            }
            return self::FAILURE;
        }
    }
}
