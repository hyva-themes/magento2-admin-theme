<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Console\Command;

use Hyva\AdminFoundation\Model\Style\Builder;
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
        $this->setName('hyva:admin:styles:build')
            ->setDescription('Build an aggregate stylesheet from enabled Admin modules')
            ->addOption('install', null, InputOption::VALUE_NONE, 'Install locked npm build dependencies');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        try {
            $io->writeln($this->builder->build((bool) $input->getOption('install')));
            return self::SUCCESS;
        } catch (Throwable $exception) {
            $io->error($exception->getPrevious()?->getMessage() ?: $exception->getMessage());
            return self::FAILURE;
        }
    }
}
