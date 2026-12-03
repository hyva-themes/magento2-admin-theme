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
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Filesystem\Io\File;
use Magento\Framework\View\Asset\File as Asset;
use Magento\Framework\View\Asset\Repository;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StylesTest extends TestCase
{
    private const CURRENT = '_cache/hyva-admin/a/native-1.css';
    private const LAST = '_cache/hyva-admin/b/native-2.css';

    public static function states(): array
    {
        return [
            'current build' => [self::CURRENT, null, true, Styles::STATE_CURRENT, ['static/' . self::CURRENT, 'static/Vendor_Module::page.css'], false],
            'outdated build is used while rebuilding' => [null, self::LAST, true, Styles::STATE_STALE, ['static/' . self::LAST, 'static/Vendor_Module::page.css'], true],
            'no build shows the build screen' => [null, null, true, Styles::STATE_MISSING, ['static/Vendor_Module::page.css'], true],
            'failed build keeps the last stylesheet' => [null, self::LAST, false, Styles::STATE_FAILED, ['static/' . self::LAST, 'static/Vendor_Module::page.css'], false],
            'failed first build falls back to the shipped host' => [null, null, false, Styles::STATE_FAILED, ['static/Vendor_Module::page.css', 'static/Hyva_AdminShell::css/admin.css'], false],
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
        self::assertSame($state === Styles::STATE_MISSING, $styles->isBuilding());
    }

    public function testBuildConfigNamesTheSurfaceAndFallback(): void
    {
        $config = $this->styles(null, null, true)->getBuildConfig(true);

        self::assertSame('compat', $config['surface']);
        self::assertSame('Hyva/admin', $config['theme']);
        self::assertSame('static/Hyva_AdminShell::css/admin-compatibility.css', $config['fallback']);
        self::assertSame('admin/hyva_admin_styles/build/index', $config['url']);
        self::assertSame('key', $config['form-key']);
    }

    private function styles(?string $current, ?string $last, bool $canRetry): Styles
    {
        $aggregate = $this->createStub(Aggregate::class);
        $aggregate->method('getValidPath')->willReturn($current);
        $aggregate->method('getLastPath')->willReturn($last);
        $buildState = $this->createStub(BuildState::class);
        $buildState->method('canRetry')->willReturn($canRetry);
        $assets = $this->createStub(Repository::class);
        $assets->method('getUrl')->willReturnCallback(static fn (string $id): string => 'static/' . $id);
        $assets->method('createArbitrary')->willReturnCallback(function (string $file, string $dir): Asset {
            $asset = $this->createStub(Asset::class);
            $asset->method('getUrl')->willReturn('static/' . $dir . '/' . $file);
            return $asset;
        });
        $io = $this->createStub(File::class);
        $io->method('getPathInfo')->willReturnCallback(static fn (string $path): array => pathinfo($path));
        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getThemePath')->willReturn('Hyva/admin');
        $design = $this->createStub(DesignInterface::class);
        $design->method('getDesignTheme')->willReturn($theme);
        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(static fn (string $route): string => 'admin/' . $route);
        $formKey = $this->createStub(FormKey::class);
        $formKey->method('getFormKey')->willReturn('key');

        return new Styles($this->createStub(Registry::class), $aggregate, $buildState, $assets, $io, $design, $url, $formKey);
    }
}
