<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\ViewModel;

use Hyva\AdminFoundation\Model\Style\Aggregate;
use Hyva\AdminFoundation\Model\Style\BuildState;
use Hyva\AdminFoundation\Model\Style\Registry;
use Hyva\AdminFoundation\ViewModel\Styles;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\State;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Filesystem\Io\File;
use Magento\Framework\View\Asset\File as Asset;
use Magento\Framework\View\Asset\Repository;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StylesTest extends TestCase
{
    private const CURRENT = '_cache/admin/a/native-1.css';
    private const LAST = '_cache/admin/b/native-2.css';

    public static function states(): array
    {
        return [
            'current build' => [self::CURRENT, null, true, Styles::STATE_CURRENT, ['static/' . self::CURRENT, 'static/Vendor_Module::page.css'], false],
            'outdated build is used while rebuilding' => [null, self::LAST, true, Styles::STATE_STALE, ['static/' . self::LAST, 'static/Vendor_Module::page.css'], true],
            'no build shows the build screen' => [null, null, true, Styles::STATE_MISSING, ['static/Vendor_Module::page.css'], true],
            'failed build keeps the last stylesheet' => [null, self::LAST, false, Styles::STATE_FAILED, ['static/' . self::LAST, 'static/Vendor_Module::page.css'], false],
            'failed first build shows the error on the build screen' => [null, null, false, Styles::STATE_FAILED, ['static/Vendor_Module::page.css'], true],
        ];
    }

    /** @param string[] $urls */
    #[DataProvider('states')]
    public function testChoosesTheStylesheet(?string $current, ?string $last, bool $canRetry, string $state, array $urls, bool $build): void
    {
        $styles = $this->styles($current, $last, $canRetry);

        self::assertSame($state, $styles->getState());
        self::assertSame($urls, $styles->getUrls(false, ['Vendor_Module::page.css']));
        self::assertSame($build, $styles->needsBuild());
        self::assertSame($current === null && $last === null, $styles->isBuilding());
    }

    public function testBuildConfigNamesTheSurface(): void
    {
        $config = $this->styles(null, null, true)->getBuildConfig(true);

        self::assertSame('compat', $config['surface']);
        self::assertSame('Hyva/admin', $config['theme']);
        self::assertArrayNotHasKey('fallback', $config, 'No stylesheet ships with the package');
        self::assertSame('admin/hyva_admin_styles/build/index', $config['url']);
        self::assertSame('key', $config['form-key']);
    }

    public static function buildErrorReaders(): array
    {
        return [
            'developer mode' => [State::MODE_DEVELOPER, false, true],
            'system administrator' => [State::MODE_PRODUCTION, true, true],
            'restricted role' => [State::MODE_PRODUCTION, false, false],
            'restricted role in default mode' => [State::MODE_DEFAULT, false, false],
        ];
    }

    #[DataProvider('buildErrorReaders')]
    public function testShowsBuildErrorDetailsOnlyToDevelopersAndSystemAdministrators(string $mode, bool $system, bool $details): void
    {
        $message = 'Admin styles could not be built: mkdir(): Permission denied /var/www/pub/static/_cache/admin';
        $failure = ['fingerprint' => 'fp', 'message' => $message, 'time' => time()];
        $styles = $this->styles(null, null, false, $failure, $mode, $system);

        self::assertSame($details, $styles->canSeeBuildDetails());
        $shown = $styles->getBuildError();
        self::assertSame($details, $shown === $message);
        if (!$details) {
            self::assertStringNotContainsString('/var/www', (string) $shown);
            self::assertStringContainsString('exception log', (string) $shown);
        }
    }

    public function testHasNoBuildErrorWithoutAFailure(): void
    {
        self::assertNull($this->styles(null, null, true, null, State::MODE_PRODUCTION, false)->getBuildError());
    }

    public function testCompatibilityPagesOnAnotherBackendThemeUseTheConfiguredAdminTheme(): void
    {
        $legacy = $this->theme('Vendor/backend', ['adminhtml/Magento/backend']);
        $child = $this->theme('Acme/operations', ['adminhtml/Hyva/admin-reset', 'adminhtml/Hyva/admin']);

        self::assertSame('Acme/operations', $this->styles(null, null, true, design: $legacy, configured: $child)->getThemeCode());
        self::assertSame('Hyva/admin', $this->styles(null, null, true, design: $legacy)->getThemeCode());
        self::assertSame('Hyva/admin', $this->styles(null, null, true, design: $legacy, configured: $legacy)->getThemeCode());
        self::assertSame('Acme/operations', $this->styles(null, null, true, design: $child)->getThemeCode());
    }

    /** @param string[] $ancestors */
    private function theme(string $path, array $ancestors): ThemeInterface
    {
        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getThemePath')->willReturn($path);
        $theme->method('getFullPath')->willReturn('adminhtml/' . $path);
        $theme->method('getInheritedThemes')->willReturnCallback(function () use ($ancestors, $theme): array {
            return [...array_map(function (string $full): ThemeInterface {
                $parent = $this->createStub(ThemeInterface::class);
                $parent->method('getFullPath')->willReturn($full);
                return $parent;
            }, $ancestors), $theme];
        });
        return $theme;
    }

    /** @param array{fingerprint: ?string, message: string, time: int}|null $failure */
    private function styles(
        ?string $current,
        ?string $last,
        bool $canRetry,
        ?array $failure = null,
        string $mode = State::MODE_DEVELOPER,
        bool $system = true,
        ?ThemeInterface $design = null,
        ?ThemeInterface $configured = null
    ): Styles {
        $aggregate = $this->createStub(Aggregate::class);
        $aggregate->method('getValidPath')->willReturn($current);
        $aggregate->method('getLastPath')->willReturn($last);
        $buildState = $this->createStub(BuildState::class);
        $buildState->method('canRetry')->willReturn($canRetry);
        $buildState->method('getFailure')->willReturn($failure);
        $assets = $this->createStub(Repository::class);
        $assets->method('getUrl')->willReturnCallback(static fn (string $id): string => 'static/' . $id);
        $assets->method('createArbitrary')->willReturnCallback(function (string $file, string $dir): Asset {
            $asset = $this->createStub(Asset::class);
            $asset->method('getUrl')->willReturn('static/' . $dir . '/' . $file);
            return $asset;
        });
        $io = $this->createStub(File::class);
        $io->method('getPathInfo')->willReturnCallback(static fn (string $path): array => pathinfo($path));
        $theme = $design ?? $this->theme('Hyva/admin', []);
        $design = $this->createStub(DesignInterface::class);
        $design->method('getDesignTheme')->willReturn($theme);
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn($configured?->getThemePath());
        $themes = $this->createStub(ThemeProviderInterface::class);
        $themes->method('getThemeByFullPath')->willReturn($configured);
        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(static fn (string $route): string => 'admin/' . $route);
        $formKey = $this->createStub(FormKey::class);
        $formKey->method('getFormKey')->willReturn('key');

        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            static fn (string $resource): bool => $system && $resource === Styles::DETAILS_RESOURCE
        );
        $appState = $this->createStub(State::class);
        $appState->method('getMode')->willReturn($mode);

        return new Styles(
            $this->createStub(Registry::class),
            $aggregate,
            $buildState,
            $assets,
            $io,
            $design,
            $url,
            $formKey,
            $authorization,
            $appState,
            $config,
            $themes
        );
    }
}
