<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\MediaGallery;

use Magento\Cms\Model\Wysiwyg\Images\Storage;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\DriverInterface;
use Magento\Framework\Serialize\Serializer\Serialize;

class FilesystemFolderDeletion
{
    private const ROOTS = 'system/media_storage_configuration/allowed_resources/media_gallery_image_folders';
    private const MAX_ENTRIES = 1500;

    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly FilesystemFolders $folders,
        private readonly ScopeConfigInterface $config,
        private readonly EncryptorInterface $encryptor,
        private readonly Serialize $serializer
    ) {
    }

    public function canDelete(string $path): bool
    {
        $media = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);
        $relative = trim($media->getRelativePath($path), '/');
        $allowed = false;
        foreach ((array) $this->config->getValue(self::ROOTS) as $root) {
            $root = trim((string) $root, '/');
            if ($root === '') {
                continue;
            }
            if ($root === $relative || str_starts_with($root, $relative . '/')) {
                return false;
            }
            $allowed = $allowed || str_starts_with($relative, $root . '/');
        }

        return $allowed;
    }

    public function revision(string $path): ?string
    {
        return $this->inspect($path)['revision'] ?? null;
    }

    /**
     * The folder's revision plus what deleting it removes: files and sub-folders (thumbnails not counted).
     *
     * @return array{revision: string, files: int, folders: int}|null
     */
    public function inspect(string $path): ?array
    {
        if (!$this->canDelete($path)) {
            return null;
        }

        try {
            clearstatcache(true);
            $root = $this->folders->root();
            $path = rtrim($path, '/');
            if (!str_starts_with($path, $root . '/')) {
                return null;
            }
            $driver = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA)->getDriver();
            $physicalRoot = $driver->getRealPath($root);
            if ($physicalRoot === false || !$driver->isDirectory($path)) {
                return null;
            }
            $suffix = substr($path, strlen($root));
            $entries = $this->entries($driver, $path, $physicalRoot . $suffix);
            $thumbnail = '/' . Storage::THUMBS_DIRECTORY_NAME . $suffix;
            if ($entries === null || ($driver->isExists($root . $thumbnail)
                && $this->entries($driver, $root . $thumbnail, $physicalRoot . $thumbnail) === null)
            ) {
                return null;
            }

            $folders = 0;
            foreach ($entries as $entry => $stat) {
                $folders += $entry !== $path && ((int) ($stat['mode'] ?? 0) & 0170000) === 0040000 ? 1 : 0;
            }

            return [
                'revision' => $this->encryptor->hash($this->serializer->serialize($entries)),
                'files' => count($entries) - $folders - 1,
                'folders' => $folders,
            ];
        } catch (LocalizedException | \InvalidArgumentException) {
            return null;
        }
    }

    private function entries(DriverInterface $driver, string $path, string $physical): ?array
    {
        $entries = [];
        $queue = [$path];
        while ($queue) {
            $entry = array_pop($queue);
            if ($driver->getRealPath($entry) !== $physical . substr($entry, strlen($path))) {
                return null;
            }
            if ($driver->isDirectory($entry)) {
                $children = $driver->readDirectory($entry);
                if (count($entries) + count($queue) + count($children) >= self::MAX_ENTRIES) {
                    return null;
                }
                array_push($queue, ...$children);
            } elseif (!$driver->isFile($entry)) {
                return null;
            }
            $entries[$entry] = array_intersect_key(
                $driver->stat($entry),
                array_flip(['dev', 'ino', 'mode', 'size', 'mtime', 'ctime'])
            );
        }

        return $entries;
    }
}
