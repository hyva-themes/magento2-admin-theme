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
use Hyva\AdminFoundation\Model\Style\Registry;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Filesystem\Io\File;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Framework\View\Asset\Repository;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Chooses the admin stylesheet for a page.
 *
 * - current: the stylesheet built from the current sources (or for the current release in production);
 * - stale: an older build of the theme. The page uses it and asks the server to rebuild in the background;
 * - missing: no build yet. The page shows the "Building the admin theme" screen until the build is ready;
 * - failed: no build and the last attempt failed. The page uses the host stylesheet shipped with the package.
 */
class Styles implements ArgumentInterface, ResetAfterRequestInterface
{
    public const STATE_CURRENT = 'current';
    public const STATE_STALE = 'stale';
    public const STATE_MISSING = 'missing';
    public const STATE_FAILED = 'failed';
    private const SHIPPED = [
        Aggregate::NATIVE => 'Hyva_AdminShell::css/admin.css',
        Aggregate::COMPAT => 'Hyva_AdminShell::css/admin-compatibility.css',
    ];

    /** @var array<string, array{state: string, url: ?string}> */
    private array $resolved = [];

    public function __construct(
        private readonly Registry $registry,
        private readonly Aggregate $aggregate,
        private readonly BuildState $buildState,
        private readonly Repository $assets,
        private readonly File $file,
        private readonly DesignInterface $design,
        private readonly UrlInterface $url,
        private readonly FormKey $formKey
    ) {
    }

    public function getThemeCode(): string
    {
        return (string) $this->design->getDesignTheme()->getThemePath();
    }

    public function _resetState(): void
    {
        $this->resolved = [];
    }

    public function hasAggregate(bool $compatibility = false): bool
    {
        return $this->resolve($compatibility)['state'] === self::STATE_CURRENT;
    }

    public function getState(bool $compatibility = false): string
    {
        return $this->resolve($compatibility)['state'];
    }

    /** Whether the page should show the build screen and wait for its stylesheet. */
    public function isBuilding(bool $compatibility = false): bool
    {
        return $this->getState($compatibility) === self::STATE_MISSING;
    }

    /** Whether the page should ask the server to build its stylesheet. */
    public function needsBuild(bool $compatibility = false): bool
    {
        return in_array($this->getState($compatibility), [self::STATE_STALE, self::STATE_MISSING], true);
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
        $resolved = $this->resolve($compatibility);
        $additional = array_map($this->assets->getUrl(...), array_values($additionalAssets));
        if ($resolved['url'] !== null) {
            return [$resolved['url'], ...$additional];
        }

        return $resolved['state'] === self::STATE_FAILED
            ? [...$additional, $this->getShippedUrl($compatibility)]
            : $additional;
    }

    public function getStylesheetUrl(bool $compatibility = false): ?string
    {
        return $this->resolve($compatibility)['url'];
    }

    public function getShippedUrl(bool $compatibility = false): string
    {
        return $this->assets->getUrl(self::SHIPPED[$this->surface($compatibility)]);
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
            'fallback' => $this->getShippedUrl($compatibility),
        ];
    }

    /** The message of the theme's last failed build, if any. */
    public function getBuildError(): ?string
    {
        return $this->buildState->getFailure($this->getThemeCode())['message'] ?? null;
    }

    public function getUrlForPath(string $path): string
    {
        $info = $this->file->getPathInfo($path);
        return $this->assets->createArbitrary($info['basename'], $info['dirname'])->getUrl();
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
            // An older build is better than the shipped host: it has every module's styles.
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
