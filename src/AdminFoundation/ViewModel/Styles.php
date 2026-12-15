<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\ViewModel;

use Hyva\AdminFoundation\Model\Style\Aggregate;
use Hyva\AdminFoundation\Model\Style\BuildState;
use Hyva\AdminFoundation\Model\Style\ThemeSources;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Hyva\AdminFoundation\Model\Style\Registry;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\State;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Filesystem\Io\File;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Framework\View\Asset\Repository;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Chooses the admin stylesheet for a page.
 *
 * - current: the stylesheet built from the current sources (or for the current release in production);
 * - stale: an older build of the theme. The page uses it and asks the server to rebuild in the background;
 * - missing: no build yet. The page shows the "Building the admin theme" screen until the build is ready;
 * - failed: the last attempt failed less than a minute ago. The page uses the theme's last build; without one it
 *   shows the build screen, which reports the error.
 */
class Styles implements ArgumentInterface, ResetAfterRequestInterface
{
    public const STATE_CURRENT = 'current';
    public const STATE_STALE = 'stale';
    public const STATE_MISSING = 'missing';
    public const STATE_FAILED = 'failed';
    /** The Admin Design setting: the backend theme an admin picked, which may be a Hyvä admin child theme. */
    public const XML_PATH_ACTIVE_THEME = 'admin/system_admin_design/active_theme';
    /** Roles allowed this resource see build errors with server paths and compiler output. */
    public const DETAILS_RESOURCE = 'Magento_Backend::system';

    /** @var array<string, array{state: string, url: ?string}> */
    private array $resolved = [];
    private ?string $themeCode = null;

    public function __construct(
        private readonly Registry $registry,
        private readonly Aggregate $aggregate,
        private readonly BuildState $buildState,
        private readonly Repository $assets,
        private readonly File $file,
        private readonly DesignInterface $design,
        private readonly UrlInterface $url,
        private readonly FormKey $formKey,
        private readonly AuthorizationInterface $authorization,
        private readonly State $appState,
        private readonly ScopeConfigInterface $config,
        private readonly ThemeProviderInterface $themes
    ) {
    }

    /**
     * The Hyvä admin theme whose stylesheet the page uses.
     *
     * A Hyvä page renders with its theme. Compatibility-shell pages and AJAX requests render with the store's backend
     * theme, which need not be a Hyvä admin theme: they use the same theme a Hyvä page would get, the Admin Design
     * setting when that is a Hyvä admin theme, else the configured Hyvä admin theme, else Hyva/admin. So every
     * request type shares one stylesheet and one set of style overrides (as SelectTheme and BuildDeployedStyles pick).
     */
    public function getThemeCode(): string
    {
        if ($this->themeCode === null) {
            $design = $this->design->getDesignTheme();
            $this->themeCode = match (true) {
                $this->isAdminTheme($design) => (string) $design->getThemePath(),
                default => $this->configuredTheme(self::XML_PATH_ACTIVE_THEME)
                    ?? $this->configuredTheme(SelectTheme::XML_PATH_THEME)
                    ?? ThemeSources::BASE,
            };
        }

        return $this->themeCode;
    }

    /** The theme path a setting names (by id or path), when it is a Hyvä admin theme. */
    private function configuredTheme(string $path): ?string
    {
        $value = $this->config->getValue($path);
        $theme = match (true) {
            is_numeric($value) => $this->themes->getThemeById((int) $value),
            is_string($value) && $value !== '' => $this->themes->getThemeByFullPath(Area::AREA_ADMINHTML . '/' . $value),
            default => null,
        };

        return $theme !== null && $theme->getId() && $this->isAdminTheme($theme) ? (string) $theme->getThemePath() : null;
    }

    public function _resetState(): void
    {
        $this->resolved = [];
        $this->themeCode = null;
    }

    private function isAdminTheme(ThemeInterface $theme): bool
    {
        if ($theme->getThemePath() === ThemeSources::BASE) {
            return true;
        }
        foreach ($theme->getInheritedThemes() ?? [] as $parent) {
            if ($parent->getFullPath() === Area::AREA_ADMINHTML . '/' . ThemeSources::BASE) {
                return true;
            }
        }
        return false;
    }

    public function hasAggregate(bool $compatibility = false): bool
    {
        return $this->resolve($compatibility)['state'] === self::STATE_CURRENT;
    }

    public function getState(bool $compatibility = false): string
    {
        return $this->resolve($compatibility)['state'];
    }

    /** Whether the page has no stylesheet: it shows the build screen and waits for one. */
    public function isBuilding(bool $compatibility = false): bool
    {
        return $this->resolve($compatibility)['url'] === null;
    }

    /** Whether the page should ask the server for its stylesheet. */
    public function needsBuild(bool $compatibility = false): bool
    {
        return $this->isBuilding($compatibility) || $this->getState($compatibility) === self::STATE_STALE;
    }

    /**
     * Stylesheet URLs in cascade order. While the build screen is shown the admin stylesheet is left out: the build
     * script inserts it.
     *
     * @param string[] $additionalAssets
     * @return string[]
     */
    public function getUrls(bool $compatibility = false, array $additionalAssets = []): array
    {
        $url = $this->resolve($compatibility)['url'];
        $additional = array_map($this->assets->getUrl(...), array_values($additionalAssets));

        return $url !== null ? [$url, ...$additional] : $additional;
    }

    public function getStylesheetUrl(bool $compatibility = false): ?string
    {
        return $this->resolve($compatibility)['url'];
    }

    /** @return array<string, string> data attributes for the build script */
    public function getBuildConfig(bool $compatibility = false): array
    {
        return [
            'url' => $this->url->getUrl('hyva_admin_styles/build/index'),
            'form-key' => $this->formKey->getFormKey(),
            'theme' => $this->getThemeCode(),
            'surface' => $this->surface($compatibility),
            'state' => $this->getState($compatibility),
        ];
    }

    /**
     * The message of the theme's last failed build, if any. Admins who may not see the details get a fixed message;
     * the full one is in the exception log.
     */
    public function getBuildError(): ?string
    {
        $message = $this->buildState->getFailure($this->getThemeCode())['message'] ?? null;
        if ($message === null || $this->canSeeBuildDetails()) {
            return $message;
        }

        return (string) __('The details are in the exception log.');
    }

    /** Whether the current admin may read build errors, which carry server paths and compiler output. */
    public function canSeeBuildDetails(): bool
    {
        return $this->appState->getMode() === State::MODE_DEVELOPER
            || $this->authorization->isAllowed(self::DETAILS_RESOURCE);
    }

    /**
     * The static URL of a published stylesheet, by its path under pub/static.
     *
     * Not the asset's own getUrl(): with "Minify CSS Files" on, Magento adds ".min" to every asset path, and the
     * published stylesheet has no minified copy, so the admin would load without its styles.
     *
     * @param string $path
     * @return string
     */
    public function getUrlForPath(string $path): string
    {
        $info = $this->file->getPathInfo($path);
        $context = $this->assets->createArbitrary($info['basename'], $info['dirname'])->getContext();

        return rtrim((string) $context->getBaseUrl(), '/') . '/'
            . ltrim(trim((string) $context->getPath(), '/') . '/' . $info['basename'], '/');
    }

    /** @return array{state: string, url: ?string} */
    private function resolve(bool $compatibility): array
    {
        $surface = $this->surface($compatibility);
        if (isset($this->resolved[$surface])) {
            return $this->resolved[$surface];
        }
        $theme = $this->getThemeCode();
        $current = $this->aggregate->getValidPath($theme, $surface);
        if ($current !== null) {
            return $this->resolved[$surface] = ['state' => self::STATE_CURRENT, 'url' => $this->getUrlForPath($current)];
        }
        $canBuild = $this->buildState->canRetry($theme, $this->registry->fingerprint($theme));
        $last = $this->aggregate->getLastPath($theme, $surface);
        if ($last !== null) {
            return $this->resolved[$surface] = [
                'state' => $canBuild ? self::STATE_STALE : self::STATE_FAILED,
                'url' => $this->getUrlForPath($last),
            ];
        }

        return $this->resolved[$surface] = ['state' => $canBuild ? self::STATE_MISSING : self::STATE_FAILED, 'url' => null];
    }

    private function surface(bool $compatibility): string
    {
        return $compatibility ? Aggregate::COMPAT : Aggregate::NATIVE;
    }
}
