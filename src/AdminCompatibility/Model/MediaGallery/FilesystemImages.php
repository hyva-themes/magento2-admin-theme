<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\MediaGallery;

use Magento\Cms\Helper\Wysiwyg\Images;
use Magento\Cms\Model\Wysiwyg\Images\Storage;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\Framework\Serialize\Serializer\Serialize;

class FilesystemImages
{
    public function __construct(
        private readonly Images $images,
        private readonly Storage $storage,
        private readonly Filesystem $filesystem,
        private readonly EncryptorInterface $encryptor,
        private readonly Serialize $serializer
    ) {
    }

    public function revision(string $folder, mixed $id): ?string
    {
        if (!is_string($id) || !preg_match('/\A[A-Za-z0-9:_-]{1,344}\z/', $id)) {
            return null;
        }
        $name = $this->images->idDecode($id);
        if (!is_string($name) || $name === '' || $name[0] === '.' || $this->images->idEncode($name) !== $id
            || str_contains($name, '/') || str_contains($name, '\\')
            || preg_match('~[\x00-\x1F]|\.htaccess~', $name) || !$this->storage->isImage($name)
        ) {
            return null;
        }

        try {
            $directory = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
            $driver = $directory->getDriver();
            $file = rtrim($folder, '/') . '/' . $name;
            $parent = $driver->getRealPath($folder);
            if ($parent === false || $driver->getRealPath($file) !== rtrim($parent, '/') . '/' . $name
                || !$directory->isFile($file)
            ) {
                return null;
            }
            $stat = $driver->stat($file);

            return $this->encryptor->getHash($this->serializer->serialize([$file, array_intersect_key($stat, array_flip(['ino', 'size', 'mtime', 'ctime']))]));
        } catch (LocalizedException) {
            return null;
        }
    }
}
