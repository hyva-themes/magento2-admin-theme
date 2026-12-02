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
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Throwable;

class Aggregate
{
    private const DIRECTORY = '_cache/hyva-admin';
    private const STYLESHEET = 'styles.css';
    private const MANIFEST = 'manifest.json';

    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly Registry $registry,
        private readonly FileDriver $fileDriver,
        private readonly State $state,
        private readonly StorageInterface $version
    ) {
    }

    public function getValidPath(string $theme = ThemeSources::BASE): ?string
    {
        $directory = $this->filesystem->getDirectoryRead(DirectoryList::STATIC_VIEW);
        if (!$directory->isDirectory(self::DIRECTORY)) {
            return null;
        }

        try {
            if ($this->state->getMode() === State::MODE_PRODUCTION) {
                $release = $this->releaseManifest($theme);
                if ($release === null || !$directory->isFile($release)) {
                    return null;
                }
                $manifest = json_decode($directory->readFile($release), true, 512, JSON_THROW_ON_ERROR);
                if (!$this->isDigest($manifest['source'] ?? null) || !$this->isDigest($manifest['css'] ?? null)) {
                    return null;
                }
                $stylesheet = self::DIRECTORY . '/' . $manifest['source'] . '/styles-' . $manifest['css'] . '.css';
                return $directory->isFile($stylesheet) && ($directory->stat($stylesheet)['size'] ?? null) === $manifest['bytes']
                    ? $stylesheet : null;
            }
            $fingerprint = $this->registry->fingerprint($theme);
            if ($fingerprint === null) {
                return null;
            }

            $path = self::DIRECTORY . '/' . $fingerprint;
            $manifestPath = $path . '/' . self::MANIFEST;
            if ($directory->isFile($manifestPath)) {
                $manifest = json_decode($directory->readFile($manifestPath), true, 512, JSON_THROW_ON_ERROR);
                $digest = $manifest['css'] ?? '';
                if (!$this->isDigest($digest)) {
                    return null;
                }
                $filename = isset($manifest['engine']) ? 'styles-' . $digest . '.css' : self::STYLESHEET;
                $stylesheet = $path . '/' . $filename;
                if (($manifest['source'] ?? null) === $fingerprint
                    && $directory->isFile($stylesheet) && $digest === hash('sha256', $directory->readFile($stylesheet))
                ) {
                    return $stylesheet;
                }
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    public function publish(string $fingerprint, string $css, string $engine = 'php', string $theme = ThemeSources::BASE): string
    {
        $release = $this->releaseManifest($theme);
        if ($release === null && $this->state->getMode() === State::MODE_PRODUCTION) {
            throw new FileSystemException(__('Deploy static content before publishing production admin styles.'));
        }
        $directory = $this->filesystem->getDirectoryWrite(DirectoryList::STATIC_VIEW);
        $path = self::DIRECTORY . '/' . $fingerprint;
        $digest = hash('sha256', $css);
        $stylesheet = $path . '/styles-' . $digest . '.css';
        $this->writeAtomic($directory, $stylesheet, $css);
        $manifest = json_encode([
            'source' => $fingerprint,
            'css' => $digest,
            'engine' => $engine,
            'bytes' => strlen($css),
        ], JSON_THROW_ON_ERROR);
        $this->writeAtomic($directory, $path . '/' . self::MANIFEST, $manifest . "\n");
        if ($release !== null) {
            $this->writeAtomic($directory, $release, $manifest . "\n");
        }

        return $directory->getAbsolutePath($stylesheet);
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
