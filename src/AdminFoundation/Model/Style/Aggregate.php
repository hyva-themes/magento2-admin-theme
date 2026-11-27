<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Style;

use Magento\Framework\App\Filesystem\DirectoryList;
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
        private readonly FileDriver $fileDriver
    ) {
    }

    public function getValidPath(): ?string
    {
        $directory = $this->filesystem->getDirectoryRead(DirectoryList::STATIC_VIEW);
        if (!$directory->isDirectory(self::DIRECTORY)) {
            return null;
        }

        try {
            $fingerprint = $this->registry->fingerprint();
            if ($fingerprint === null) {
                return null;
            }

            $path = self::DIRECTORY . '/' . $fingerprint;
            $stylesheet = $path . '/' . self::STYLESHEET;
            $manifestPath = $path . '/' . self::MANIFEST;
            if ($directory->isFile($manifestPath) && $directory->isFile($stylesheet)) {
                $manifest = json_decode($directory->readFile($manifestPath), true, 512, JSON_THROW_ON_ERROR);
                if (($manifest['source'] ?? null) === $fingerprint
                    && ($manifest['css'] ?? null) === hash('sha256', $directory->readFile($stylesheet))
                ) {
                    return $stylesheet;
                }
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    public function publish(string $fingerprint, string $css): string
    {
        $directory = $this->filesystem->getDirectoryWrite(DirectoryList::STATIC_VIEW);
        $path = self::DIRECTORY . '/' . $fingerprint;
        $stylesheet = $path . '/' . self::STYLESHEET;
        $this->writeAtomic($directory, $stylesheet, $css);
        $manifest = json_encode([
            'source' => $fingerprint,
            'css' => hash('sha256', $css),
        ], JSON_THROW_ON_ERROR);
        $this->writeAtomic($directory, $path . '/' . self::MANIFEST, $manifest . "\n");

        return $directory->getAbsolutePath($stylesheet);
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
