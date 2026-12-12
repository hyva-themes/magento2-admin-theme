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
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Hyva\AdminFoundation\ViewModel\Styles;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\State;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Filesystem\Io\File;
use Magento\Framework\View\Asset\Repository;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

/**
 * Every request type uses one stylesheet theme: a Hyvä page its design theme, and compatibility-shell pages and AJAX
 * requests (whose design theme is the store's backend theme) the Admin Design setting when it is a Hyvä admin theme,
 * then the configured Hyvä admin theme, then Hyva/admin.
 */
#[AllowMockObjectsWithoutExpectations]
class StylesThemeTest extends TestCase
{
    public function testAHyvaPageUsesItsDesignTheme(): void
    {
        $styles = $this->styles($this->theme('Agency/admin', true), ['Agency/other' => $this->theme('Agency/other', true)]);

        $this->assertSame('Agency/admin', $styles->getThemeCode());
    }

    public function testOtherRequestsUseTheAdminDesignSettingFirst(): void
    {
        $styles = $this->styles(
            $this->theme('Magento/backend', false),
            ['Agency/admin' => $this->theme('Agency/admin', true), 'Other/admin' => $this->theme('Other/admin', true)],
            [Styles::XML_PATH_ACTIVE_THEME => 'Agency/admin', SelectTheme::XML_PATH_THEME => 'Other/admin']
        );

        $this->assertSame('Agency/admin', $styles->getThemeCode());
    }

    public function testAnAdminDesignSettingThatIsNotAHyvaThemeFallsBack(): void
    {
        $themes = ['Magento/backend' => $this->theme('Magento/backend', false), 'Other/admin' => $this->theme('Other/admin', true)];

        $configured = $this->styles(
            $this->theme('Magento/backend', false),
            $themes,
            [Styles::XML_PATH_ACTIVE_THEME => 'Magento/backend', SelectTheme::XML_PATH_THEME => 'Other/admin']
        );
        $this->assertSame('Other/admin', $configured->getThemeCode());

        $base = $this->styles($this->theme('Magento/backend', false), $themes, [Styles::XML_PATH_ACTIVE_THEME => '']);
        $this->assertSame('Hyva/admin', $base->getThemeCode());
    }

    public function testAPublishedStylesheetUrlHasNoMinifiedSign(): void
    {
        // Magento's asset adds ".min" to the path when CSS minification is on; the published file has no such copy.
        $context = $this->createStub(\Magento\Framework\View\Asset\ContextInterface::class);
        $context->method('getBaseUrl')->willReturn('https://example.test/static/version1/');
        $context->method('getPath')->willReturn('_cache/admin/abc');
        $asset = $this->createStub(\Magento\Framework\View\Asset\File::class);
        $asset->method('getContext')->willReturn($context);
        $asset->method('getUrl')->willReturn('https://example.test/static/version1/_cache/admin/abc/native-1.min.css');
        $assets = $this->createMock(Repository::class);
        $assets->expects($this->once())->method('createArbitrary')->with('native-1.css', '_cache/admin/abc')
            ->willReturn($asset);
        $file = $this->createStub(File::class);
        $file->method('getPathInfo')->willReturn(['basename' => 'native-1.css', 'dirname' => '_cache/admin/abc']);

        $styles = $this->styles($this->theme('Magento/backend', false), [], [], $assets, $file);

        $this->assertSame(
            'https://example.test/static/version1/_cache/admin/abc/native-1.css',
            $styles->getUrlForPath('_cache/admin/abc/native-1.css')
        );
    }

    /**
     * @param array<string, ThemeInterface> $themes
     * @param array<string, string> $config
     */
    private function styles(
        ThemeInterface $design,
        array $themes,
        array $config = [],
        ?Repository $assets = null,
        ?File $file = null
    ): Styles {
        $designModel = $this->createStub(DesignInterface::class);
        $designModel->method('getDesignTheme')->willReturn($design);
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('getValue')->willReturnCallback(static fn (string $path) => $config[$path] ?? null);
        $provider = $this->createStub(ThemeProviderInterface::class);
        $provider->method('getThemeByFullPath')->willReturnCallback(
            fn (string $path) => $themes[substr($path, strlen('adminhtml/'))] ?? $this->theme('', false, null)
        );

        return new Styles(
            $this->createStub(Registry::class),
            $this->createStub(Aggregate::class),
            $this->createStub(BuildState::class),
            $assets ?? $this->createStub(Repository::class),
            $file ?? $this->createStub(File::class),
            $designModel,
            $this->createStub(UrlInterface::class),
            $this->createStub(FormKey::class),
            $this->createStub(AuthorizationInterface::class),
            $this->createStub(State::class),
            $scope,
            $provider
        );
    }

    private function theme(string $path, bool $hyva, ?string $id = '1'): ThemeInterface
    {
        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getThemePath')->willReturn($path);
        $theme->method('getId')->willReturn($id);
        $parent = $this->createStub(ThemeInterface::class);
        $parent->method('getFullPath')->willReturn($hyva ? 'adminhtml/Hyva/admin' : 'adminhtml/Magento/backend');
        $theme->method('getInheritedThemes')->willReturn([$parent]);

        return $theme;
    }
}
