<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Ui\Fixture;

use Hyva\AdminFoundation\ViewModel\Styles as Stylesheet;
use Hyva\AdminShell\Model\Styles\Catalog;
use Hyva\AdminShell\Model\Styles\ConstantRecipes;
use Hyva\AdminShell\Model\Styles\LayoutStyles;
use Hyva\AdminShell\Ui\Styles;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\State;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Psr\Log\LoggerInterface;

/**
 * The Styles resolver for theme `Hyva/admin` with the given layout operations, for a TestCase that defines
 * `catalog()` (usually `$this->newCatalog([...holders])`). Warnings the resolver logs are collected in `$warnings`.
 *
 * @mixin \PHPUnit\Framework\TestCase
 */
trait StylesFixture
{
    /** @var list<string> */
    private array $warnings = [];

    abstract private function catalog(): Catalog;

    private function styles(array $operations, string $mode = State::MODE_DEVELOPER): Styles
    {
        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getId')->willReturn('8');
        $themes = $this->createStub(ThemeProviderInterface::class);
        $themes->method('getThemeByFullPath')->willReturn($theme);
        $stylesheet = $this->createStub(Stylesheet::class);
        $stylesheet->method('getThemeCode')->willReturn('Hyva/admin');
        $layoutStyles = $this->createStub(LayoutStyles::class);
        $layoutStyles->method('operations')->willReturn($operations);

        return new Styles($this->catalog(), $layoutStyles, $themes, $stylesheet, $this->state($mode), $this->logger());
    }

    /**
     * @param array<string, class-string> $holders
     * @param array<string, string> $aliases
     */
    private function newCatalog(array $holders, array $aliases = []): Catalog
    {
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('load')->willReturn(false);

        return new Catalog($cache, $this->state(State::MODE_PRODUCTION), new ConstantRecipes(), $holders, $aliases);
    }

    private function state(string $mode): State
    {
        $state = $this->createStub(State::class);
        $state->method('getMode')->willReturn($mode);

        return $state;
    }

    private function logger(): LoggerInterface
    {
        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('warning')->willReturnCallback(function ($message): void {
            $this->warnings[] = (string) $message;
        });

        return $logger;
    }
}
