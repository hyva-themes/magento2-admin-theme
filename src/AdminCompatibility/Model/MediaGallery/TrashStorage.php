<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\MediaGallery;

use Magento\Cms\Model\Wysiwyg\Images\Storage;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Filesystem\Driver\StatefulFile;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\MediaGalleryApi\Api\IsPathExcludedInterface;
use Magento\MediaGalleryRenditionsApi\Api\GetRenditionPathInterface;
use Magento\MediaStorage\Helper\File\Storage\Database;
use Psr\Log\LoggerInterface;

class TrashStorage
{
    private const DIRECTORY = 'hyva-admin/media-trash';

    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly IsPathExcludedInterface $excluded,
        private readonly Database $database,
        private readonly Manager $modules,
        private readonly ObjectManagerInterface $objects,
        private readonly LoggerInterface $logger
    ) {
    }

    public function isAvailable(): bool
    {
        if ($this->database->checkDbUsage()) {
            return false;
        }
        $driver = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA)->getDriver();

        return $driver instanceof File || $driver instanceof StatefulFile;
    }

    public function move(string $path, string $key): void
    {
        $media = $this->media();
        $this->validatePath($media, $path);
        if (!$media->isFile($path)) {
            throw new LocalizedException(__('This media asset is unavailable.'));
        }
        $trash = $this->trash($key, true);
        $archive = self::DIRECTORY . '/' . $key;
        if ($trash->isExist($archive)) {
            throw new LocalizedException(__('The file already exists in Trash.'));
        }
        try {
            $media->renameFile($path, $archive, $trash);
        } catch (FileSystemException $failure) {
            // The local driver can move the file successfully and then fail to change its permissions.
            if ($media->isFile($path) || !$trash->isFile($archive)) {
                throw new LocalizedException(__('The file could not be moved to Trash.'), $failure);
            }
        }
    }

    public function restore(string $path, string $key): array
    {
        $media = $this->media();
        $trash = $this->trash($key, false);
        $archive = self::DIRECTORY . '/' . $key;
        $this->validatePath($media, $path, true);
        if ($media->isExist($path)) {
            throw new LocalizedException(__('A file already exists at the original location.'));
        }
        if (!$trash->isFile($archive)) {
            throw new LocalizedException(__('The original file is missing from Trash.'));
        }

        $source = $trash->getAbsolutePath($archive);
        $destination = $media->getAbsolutePath($path);
        if (!$this->link($source, $destination)) {
            $parent = $media->getDriver()->getParentDirectory($path);
            $temporary = $parent . '/.hyva-media-' . bin2hex(random_bytes(16));
            try {
                $trash->copyFile($archive, $temporary, $media);
                if (!$this->link($media->getAbsolutePath($temporary), $destination)) {
                    throw new LocalizedException(__('The file could not be restored. Check the original folder and try again.'));
                }
            } finally {
                try {
                    $media->delete($temporary);
                } catch (FileSystemException $failure) {
                    $this->logger->warning('Could not remove a temporary restored media file', ['exception' => $failure]);
                }
            }
        }

        return $media->stat($path);
    }

    public function removeRestoredFile(string $path, array $expected): void
    {
        $media = $this->media();
        $this->validatePath($media, $path);
        if ($media->isFile($path)) {
            $restored = $media->stat($path);
            if ($expected['dev'] === $restored['dev'] && $expected['ino'] === $restored['ino']) {
                $media->delete($path);
            }
        }
    }

    public function purge(string $key, bool $restored = false): void
    {
        $trash = $this->trash($key, false);
        $archive = self::DIRECTORY . '/' . $key;
        if ($trash->isFile($archive)) {
            $trash->delete($archive);
        } elseif (!$restored) {
            throw new LocalizedException(__('The archived file is unavailable on this node.'));
        }
    }

    public function removeDerivedFiles(string $path): void
    {
        if (!$this->isAvailable()) {
            return;
        }
        $media = $this->media();
        if ($media->isExist($path)) {
            return;
        }

        $files = [Storage::THUMBS_DIRECTORY_NAME . '/' . $path];
        if ($this->modules->isEnabled('Magento_MediaGalleryRenditions')
            && interface_exists(GetRenditionPathInterface::class)
        ) {
            $rendition = $this->objects->get(GetRenditionPathInterface::class)->execute($path);
            if (preg_match('~\A\.[a-zA-Z0-9_-]+/' . preg_quote($path, '~') . '\z~', $rendition)) {
                $files[] = $rendition;
            }
        }

        $driver = $media->getDriver();
        $root = $driver->getRealPath($media->getAbsolutePath());
        foreach ($files as $file) {
            if ($root !== false && $driver->getRealPath($media->getAbsolutePath($file)) === rtrim($root, '/') . '/' . $file
                && $media->isFile($file) && !$media->isExist($path)
            ) {
                $media->delete($file);
            }
        }
    }

    private function link(string $source, string $destination): bool
    {
        // Atomically claim an unused destination. Rename and copy can overwrite a concurrent upload.
        // phpcs:ignore Magento2.Functions.DiscouragedFunction, Generic.PHP.NoSilencedErrors
        return @link($source, $destination);
    }

    private function media(): WriteInterface
    {
        if (!$this->isAvailable()) {
            throw new LocalizedException(__('Trash is unavailable for the current media storage configuration.'));
        }

        return $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
    }

    private function trash(string $key, bool $create): WriteInterface
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/', $key)) {
            throw new \InvalidArgumentException('Invalid media trash key.');
        }

        $var = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
        $root = $var->getDriver()->getRealPath($var->getAbsolutePath());
        $path = $var->getAbsolutePath(self::DIRECTORY);
        $parent = $var->getDriver()->getRealPath($var->getDriver()->getParentDirectory($path));
        $real = $var->getDriver()->getRealPath($path);
        if ($root === false || ($parent !== false && $parent !== rtrim($root, '/') . '/hyva-admin')
            || ($real !== false && $real !== rtrim($root, '/') . '/' . self::DIRECTORY)
            || ($real === false && $var->isExist(self::DIRECTORY))
        ) {
            throw new LocalizedException(__('The media trash directory is unavailable.'));
        }
        if ($create && $real === false) {
            $var->create(self::DIRECTORY);
            $real = $var->getDriver()->getRealPath($path);
        }
        $existing = $var->getDriver()->getRealPath($path . '/' . $key);
        if ($existing !== false && $existing !== $real . '/' . $key) {
            throw new LocalizedException(__('The media trash file is unavailable.'));
        }

        return $var;
    }

    private function validatePath(WriteInterface $media, string $path, bool $restoring = false): void
    {
        if ($path === '' || trim($path, '/') !== $path || str_contains($path, ':')
            || preg_match('~(?:^|/)\.[^/]*(?:/|$)|//|[\\\\\x00-\x1f\x7f]~', $path)
            || $this->excluded->execute($path)
        ) {
            throw new LocalizedException(__('This media path is unavailable.'));
        }

        clearstatcache(true);
        $driver = $media->getDriver();
        $root = $driver->getRealPath($media->getAbsolutePath());
        $parent = str_contains($path, '/') ? $driver->getParentDirectory($path) . '/' : '';
        $parentPath = $driver->getRealPath($media->getAbsolutePath($parent));
        if ($restoring && $root !== false && $parentPath === false && $parent !== '') {
            throw new LocalizedException(__('Recreate the original folder at %1, then restore the image.', rtrim($parent, '/')));
        }
        $real = $driver->getRealPath($media->getAbsolutePath($path));
        if ($root === false || $parentPath !== rtrim(rtrim($root, '/') . '/' . $parent, '/')
            || ($real !== false && $real !== rtrim($root, '/') . '/' . $path)
        ) {
            throw new LocalizedException(__('The original media folder is unavailable.'));
        }
    }
}
