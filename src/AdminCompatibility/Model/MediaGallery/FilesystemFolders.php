<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\MediaGallery;

use Magento\Cms\Helper\Wysiwyg\Images;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Theme\Helper\Storage as StorageTree;

class FilesystemFolders
{
    public function __construct(
        private readonly Images $images,
        private readonly Filesystem $filesystem
    ) {
    }

    public function isNode(mixed $node): bool
    {
        if ($node === StorageTree::NODE_ROOT) {
            return true;
        }
        if (!is_string($node) || !preg_match('/\A[A-Za-z0-9:_-]{1,512}\z/', $node)) {
            return false;
        }
        $path = $this->images->idDecode($node);
        return is_string($path) && trim($path, '/') !== '' && !str_contains($path, '\\')
            && !preg_match('~(?:^|/)\.{1,2}(?:/|$)|[\x00-\x1f]~', $path);
    }

    public function root(): string
    {
        return rtrim($this->images->getStorageRoot(), '/');
    }

    public function resolve(string $node): ?string
    {
        $directory = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
        $path = $this->images->convertIdToPath($node);
        if (!$directory->isDirectory($path)) {
            return null;
        }
        if ($node === StorageTree::NODE_ROOT) {
            return $path;
        }

        return $node === $this->images->convertPathToId($path) && $this->contains($path) ? $path : null;
    }

    public function contains(string $path): bool
    {
        $driver = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA)->getDriver();
        $root = $driver->getRealPath($this->root());
        $resolved = $driver->getRealPath($path);

        return $root !== false && $resolved !== false && str_starts_with($resolved, rtrim($root, '/') . '/');
    }

    public function writablePath(string $node): ?string
    {
        if ($node === StorageTree::NODE_ROOT || ($path = $this->resolve($node)) === null) {
            return null;
        }
        $directory = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
        $driver = $directory->getDriver();
        $root = $this->root();
        $physicalRoot = $driver->getRealPath($root);
        $physicalPath = $driver->getRealPath($path);

        return $physicalRoot !== false && $physicalPath === rtrim($physicalRoot, '/') . substr($path, strlen($root))
            && $directory->isWritable($path) ? $path : null;
    }
}
