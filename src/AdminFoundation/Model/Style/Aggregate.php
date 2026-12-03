<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Style;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\State;
use Magento\Framework\App\View\Deployment\Version\StorageInterface;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\ReadInterface;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Throwable;

/**
 * Published admin stylesheets under pub/static/_cache/hyva-admin.
 *
 * Each build writes `<fingerprint>/native-<sha>.css` (native pages) and `<fingerprint>/compat-<sha>.css` (the
 * compatibility shell, with rem lengths rescaled for Magento's root size) and points three files at them:
 * `<fingerprint>/manifest.json`, the production release pointer and the theme's last-good pointer.
 */
class Aggregate
{
    public const NATIVE = 'native';
    public const COMPAT = 'compat';
    private const DIRECTORY = '_cache/hyva-admin';
    private const MANIFEST = 'manifest.json';
    private const SURFACES = [self::NATIVE, self::COMPAT];
    private const STALE_BUILD_SECONDS = 86400;

    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly Registry $registry,
        private readonly FileDriver $fileDriver,
        private readonly State $state,
        private readonly StorageInterface $version
    ) {
    }

    /** The stylesheet built from the current sources (development) or for the current release (production). */
    public function getValidPath(string $theme = ThemeSources::BASE, string $surface = self::NATIVE): ?string
    {
        try {
            if ($this->state->getMode() === State::MODE_PRODUCTION) {
                $release = $this->releaseManifest($theme);
                return $release === null ? null : $this->resolve($release, $surface);
            }
            $fingerprint = $this->registry->fingerprint($theme);
            return $fingerprint === null ? null : $this->resolve(self::DIRECTORY . '/' . $fingerprint . '/' . self::MANIFEST, $surface, $fingerprint);
        } catch (Throwable) {
            return null;
        }
    }

    /** The newest stylesheet published for the theme, current or not. */
    public function getLastPath(string $theme = ThemeSources::BASE, string $surface = self::NATIVE): ?string
    {
        try {
            return $this->resolve($this->lastManifest($theme), $surface);
        } catch (Throwable) {
            return null;
        }
    }

    /** @return string absolute path of the native stylesheet */
    public function publish(string $fingerprint, string $native, string $compat, string $theme = ThemeSources::BASE): string
    {
        $release = $this->releaseManifest($theme);
        if ($release === null && $this->state->getMode() === State::MODE_PRODUCTION) {
            throw new FileSystemException(__('Deploy static content before publishing production admin styles.'));
        }
        $directory = $this->filesystem->getDirectoryWrite(DirectoryList::STATIC_VIEW);
        $path = self::DIRECTORY . '/' . $fingerprint;
        $manifest = ['source' => $fingerprint, 'theme' => $theme];
        foreach ([self::NATIVE => $native, self::COMPAT => $compat] as $surface => $css) {
            $digest = hash('sha256', $css);
            $this->writeAtomic($directory, $path . '/' . $surface . '-' . $digest . '.css', $css);
            $manifest[$surface] = ['css' => $digest, 'bytes' => strlen($css)];
        }
        $json = json_encode($manifest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n";
        $this->writeAtomic($directory, $path . '/' . self::MANIFEST, $json);
        if ($release !== null) {
            $this->writeAtomic($directory, $release, $json);
        }
        $this->writeAtomic($directory, $this->lastManifest($theme), $json);
        $this->prune($directory);

        return $directory->getAbsolutePath($path . '/' . self::NATIVE . '-' . $manifest[self::NATIVE]['css'] . '.css');
    }

    private function resolve(string $manifestPath, string $surface, ?string $fingerprint = null): ?string
    {
        if (!in_array($surface, self::SURFACES, true)) {
            return null;
        }
        $directory = $this->filesystem->getDirectoryRead(DirectoryList::STATIC_VIEW);
        if (!$directory->isFile($manifestPath)) {
            return null;
        }
        $manifest = json_decode($directory->readFile($manifestPath), true, 512, JSON_THROW_ON_ERROR);
        $source = $manifest['source'] ?? null;
        $digest = $manifest[$surface]['css'] ?? null;
        if (!$this->isDigest($source) || !$this->isDigest($digest) || ($fingerprint !== null && $source !== $fingerprint)) {
            return null;
        }
        $stylesheet = self::DIRECTORY . '/' . $source . '/' . $surface . '-' . $digest . '.css';

        return $this->hasSize($directory, $stylesheet, $manifest[$surface]['bytes'] ?? null) ? $stylesheet : null;
    }

    private function hasSize(ReadInterface $directory, string $path, mixed $bytes): bool
    {
        return is_int($bytes) && $directory->isFile($path) && ($directory->stat($path)['size'] ?? null) === $bytes;
    }

    private function isDigest(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[0-9a-f]{64}$/D', $value) === 1;
    }

    private function releaseManifest(string $theme): ?string
    {
        $version = trim((string) $this->version->load());
        return $version !== '' ? self::DIRECTORY . '/releases/' . $this->registry->releaseKey($theme, $version) . '.json' : null;
    }

    private function lastManifest(string $theme): string
    {
        return self::DIRECTORY . '/last/' . hash('sha256', $theme) . '.json';
    }

    /**
     * Remove builds that no pointer refers to once they are a day old, so pages rendered with an older URL keep
     * their stylesheet while they are open.
     */
    private function prune(WriteInterface $directory): void
    {
        try {
            $referenced = [];
            foreach (['releases', 'last'] as $pointers) {
                if (!$directory->isDirectory(self::DIRECTORY . '/' . $pointers)) {
                    continue;
                }
                foreach ($directory->read(self::DIRECTORY . '/' . $pointers) as $pointer) {
                    $manifest = json_decode((string) $directory->readFile($pointer), true);
                    if (is_array($manifest) && $this->isDigest($manifest['source'] ?? null)) {
                        $referenced[$manifest['source']] = true;
                    }
                }
            }
            foreach ($directory->read(self::DIRECTORY) as $build) {
                $name = basename($build);
                if ($this->isDigest($name) && !isset($referenced[$name]) && $directory->isDirectory($build)
                    && time() - (int) ($directory->stat($build)['mtime'] ?? time()) > self::STALE_BUILD_SECONDS
                ) {
                    $directory->delete($build);
                }
            }
        } catch (Throwable) {
            // Pruning is housekeeping: a failure leaves old files behind and nothing else.
        }
    }

    private function writeAtomic(WriteInterface $directory, string $path, string $contents): void
    {
        $temporary = $this->fileDriver->getParentDirectory($path) . '/.' . bin2hex(random_bytes(12)) . '.tmp';
        try {
            if ($directory->writeFile($temporary, $contents) !== strlen($contents)) {
                throw new FileSystemException(__('Unable to write %1.', $path));
            }
            $directory->renameFile($temporary, $path);
        } finally {
            if ($directory->isFile($temporary)) {
                $directory->delete($temporary);
            }
        }
    }
}
