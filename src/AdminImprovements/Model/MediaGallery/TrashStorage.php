<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Model\MediaGallery;

use Magento\Cms\Model\Wysiwyg\Images\Storage;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Filesystem\Driver\StatefulFile;
use Magento\Framework\Filesystem\Io\File as LocalFiles;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\MediaGalleryApi\Api\IsPathExcludedInterface;
use Magento\MediaGalleryRenditionsApi\Api\GetRenditionPathInterface;
use Magento\MediaStorage\Helper\File\Storage\Database;

class TrashStorage
{
    private const DIRECTORY = 'hyva-admin/media-trash';

    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly IsPathExcludedInterface $excluded,
        private readonly Database $database,
        private readonly Manager $modules,
        private readonly ObjectManagerInterface $objects,
        private readonly LocalFiles $localFiles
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

    public function volumeId(): string
    {
        $this->media();
        $token = bin2hex(random_bytes(16));
        $directory = $this->trash($token, true);
        $marker = self::DIRECTORY . '/.volume-id';
        if (!$directory->isFile($marker)) {
            $temporary = self::DIRECTORY . '/.volume-' . $token;
            try {
                $directory->writeFile($temporary, $token, 'xb');
                $this->link($directory->getAbsolutePath($temporary), $directory->getAbsolutePath($marker));
            } finally {
                $directory->delete($temporary);
            }
        }
        if (!$directory->isFile($marker) || is_link($directory->getAbsolutePath($marker))) {
            throw new LocalizedException(__('The media archive volume is unavailable.'));
        }
        $id = $directory->readFile($marker);
        if (!preg_match('/\A[a-f0-9]{32}\z/', $id)) {
            throw new LocalizedException(__('The media archive volume is invalid.'));
        }
        return $id;
    }

    public function hasArchive(string $key): bool
    {
        return $this->trash($key, false)->isFile(self::DIRECTORY . '/' . $key);
    }

    public function archive(string $path, string $key): array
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
        $identity = $this->identity($media, $path);
        $this->copyFile($media->getAbsolutePath($path), $trash->getAbsolutePath($archive), $identity);
        $this->validatePath($media, $path);
        if ($identity !== $this->identity($media, $path)
            || $trash->stat($archive)['size'] !== $identity['size']
        ) {
            throw new LocalizedException(__('The media file changed while it was being archived.'));
        }
        return $identity;
    }

    private function copyFile(string $source, string $destination, array $expected): void
    {
        $driver = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA)->getDriver();
        try {
            $reader = $driver->fileOpen($source, 'rb');
        } catch (FileSystemException $failure) {
            throw new LocalizedException(__('The media file could not be opened.'), $failure);
        }
        try {
            $stat = fstat($reader);
            if (is_link($source) || !$stat || !$this->sameFile($stat, $expected) || ($stat['mode'] & 0170000) !== 0100000) {
                throw new LocalizedException(__('The media file changed while it was being archived.'));
            }
            try {
                $writer = $driver->fileOpen($destination, 'xb');
            } catch (FileSystemException $failure) {
                throw new LocalizedException(__('The temporary archive file could not be created.'), $failure);
            }
            try {
                if (stream_copy_to_stream($reader, $writer) !== $expected['size'] || !fsync($writer)) {
                    throw new LocalizedException(__('The archive could not be written completely.'));
                }
            } finally {
                fclose($writer);
            }
        } finally {
            fclose($reader);
        }
    }

    public function removeOriginal(string $path, string $key, array $identity, bool $pathRegistered = false): void
    {
        $archive = $this->trash($key, false)->getAbsolutePath(self::DIRECTORY . '/' . $key);
        if (!is_file($archive)) {
            throw new LocalizedException(__('The archived file is unavailable on this node.'));
        }
        $media = $this->media();
        $this->removeOwned($media, $path, $key, function (string $file, bool $verify) use ($media, $identity, $archive, $pathRegistered): bool {
            if ($pathRegistered || is_link($file) || !is_file($file)) {
                return false;
            }
            $stat = $media->getDriver()->stat($file);
            return $this->sameFile($identity, $stat) && $stat['size'] === $identity['size'] && $stat['mtime'] === $identity['mtime']
                && (!$verify || $this->sameContents($archive, $file));
        });
    }

    private function sameContents(string $first, string $second): bool
    {
        $original = hash_file('sha256', $first);
        $copy = hash_file('sha256', $second);
        if ($original === false || $copy === false) {
            throw new LocalizedException(__('The archive could not be verified.'));
        }
        return hash_equals($original, $copy);
    }

    private function removeOwned(WriteInterface $media, string $path, string $key, callable $owns): void
    {
        $file = $media->getAbsolutePath($path);
        $claim = $media->getAbsolutePath($this->temporary($path, $key) . '.claim');
        clearstatcache(true);
        if (!file_exists($claim) && !is_link($claim)) {
            if (!is_file($file)) {
                return;
            }
            $this->validatePath($media, $path);
            if (!$owns($file, false)) {
                return;
            }
            // Rename on the same volume, then check what was actually claimed before unlinking it.
            if (!$this->localFiles->mv($file, $claim)) {
                throw new LocalizedException(__('The media file could not be claimed for cleanup.'));
            }
        }
        clearstatcache(true);
        $this->validatePath($media, $path);
        if (is_link($claim) || !is_file($claim)) {
            throw new LocalizedException(__('The displaced media entry requires inspection.'));
        }
        if (!$owns($claim, true) && !$this->link($claim, $file)
            && (is_link($file) || !is_file($file) || !$this->sameFile($media->getDriver()->stat($claim), $media->getDriver()->stat($file)))
        ) {
            throw new LocalizedException(__('A concurrent upload was preserved. Resolve the destination conflict before retrying.'));
        }
        $media->getDriver()->deleteFile($claim);
    }

    private function identity(WriteInterface $directory, string $path): array
    {
        return array_intersect_key($directory->stat($path), array_flip(['dev', 'ino', 'size', 'mtime', 'ctime']));
    }

    public function assertCanRestore(string $path): void
    {
        $media = $this->media();
        $this->validatePath($media, $path, true);
        if ($media->isExist($path)) {
            throw new LocalizedException(__('A file already exists at the original location.'));
        }
    }

    public function restore(string $path, string $key): void
    {
        $media = $this->media();
        $trash = $this->trash($key, false);
        $archive = self::DIRECTORY . '/' . $key;
        $this->validatePath($media, $path, true);
        if (!$trash->isFile($archive)) {
            throw new LocalizedException(__('The original file is missing from Trash.'));
        }
        $destination = $media->getAbsolutePath($path);
        $temporary = $this->temporary($path, $key);
        if ($media->isExist($path)) {
            if ($this->ownsRestore($path, $key)) {
                return;
            }
            throw new LocalizedException(__('A file already exists at the original location.'));
        }
        $this->removeRestoreStage($path, $key);
        $this->copyFile($trash->getAbsolutePath($archive), $media->getAbsolutePath($temporary), $trash->stat($archive));
        if (!$this->link($media->getAbsolutePath($temporary), $destination)) {
            throw new LocalizedException(__('The file could not be restored. Check the original folder and try again.'));
        }
    }

    public function ownsRestore(string $path, string $key): bool
    {
        $media = $this->media();
        if (!$media->isFile($path)) {
            return false;
        }
        $this->validatePath($media, $path, true);
        return $this->ownsStagedFile($media, $path, $key, $media->getAbsolutePath($path));
    }

    private function ownsStagedFile(WriteInterface $media, string $path, string $key, string $candidate): bool
    {
        $stage = $media->getAbsolutePath($this->temporary($path, $key));
        $archive = $this->trash($key, false)->getAbsolutePath(self::DIRECTORY . '/' . $key);
        return !is_link($stage) && is_file($stage) && !is_link($candidate) && is_file($candidate)
            && $this->sameFile($media->getDriver()->stat($candidate), $media->getDriver()->stat($stage))
            && $this->sameContents($archive, $candidate);
    }

    public function hasConflictingFile(string $path, string $key): bool
    {
        $media = $this->media();
        return ($media->isExist($path) || is_link($media->getAbsolutePath($path))) && !$this->ownsRestore($path, $key);
    }

    public function discardUnpublishedRestore(string $path, string $key, bool $pathRegistered): void
    {
        $media = $this->media();
        $this->removeOwned($media, $path, $key, fn (string $candidate): bool =>
            !$pathRegistered && $this->ownsStagedFile($media, $path, $key, $candidate));
        $this->removeRestoreStage($path, $key);
    }

    private function sameFile(array $first, array $second): bool
    {
        return $first['dev'] === $second['dev'] && $first['ino'] === $second['ino'];
    }

    private function temporary(string $path, string $key): string
    {
        $parent = str_contains($path, '/') ? substr($path, 0, strrpos($path, '/') + 1) : '';
        return $parent . '.hyva-media-' . $key;
    }

    public function removeRestoreStage(string $path, string $key): void
    {
        $this->trash($key, false);
        $media = $this->media();
        $claim = $media->getAbsolutePath($this->temporary($path, $key) . '.claim');
        if (file_exists($claim) || is_link($claim)) {
            $this->removeOwned($media, $path, $key, static fn (): bool => false);
        }
        $temporary = $this->temporary($path, $key);
        if ($media->isExist($temporary) || is_link($media->getAbsolutePath($temporary))) {
            $this->validatePath($media, $path);
            if (!$media->isFile($temporary) || is_link($media->getAbsolutePath($temporary))) {
                throw new LocalizedException(__('The temporary restore file is unavailable.'));
            }
            $media->getDriver()->deleteFile($media->getAbsolutePath($temporary));
        }
    }

    public function purge(string $key): void
    {
        $trash = $this->trash($key, false);
        $archive = self::DIRECTORY . '/' . $key;
        if ($trash->isFile($archive)) {
            $trash->getDriver()->deleteFile($trash->getAbsolutePath($archive));
        } elseif ($trash->isExist($archive)) {
            throw new LocalizedException(__('The archive location is not a file.'));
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
        if (is_link($var->getAbsolutePath(self::DIRECTORY . '/' . $key))) {
            throw new LocalizedException(__('The media trash file is unavailable.'));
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
