<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\MediaGallery;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\MediaContentApi\Model\Config;
use Magento\MediaGalleryApi\Api\IsPathExcludedInterface;
use Magento\MediaGalleryUi\Controller\Adminhtml\Directories\Delete;
use Magento\MediaGalleryUi\Controller\Adminhtml\Directories\GetTree;
use Magento\MediaGalleryUi\Controller\Adminhtml\Image\OnInsert;

class EnhancedFolderDeletion
{
    public const GALLERY = 'hyva_admin_media_gallery';

    public function __construct(
        private readonly Config $gallery,
        private readonly AuthorizationInterface $authorization,
        private readonly IsPathExcludedInterface $excluded,
        private readonly FilesystemFolders $folders,
        private readonly FilesystemFolderDeletion $deletion
    ) {
    }

    public function isAllowed(bool $picker = true): bool
    {
        return $this->gallery->isEnabled()
            && $this->authorization->isAllowed(GetTree::ADMIN_RESOURCE)
            && $this->authorization->isAllowed(Delete::ADMIN_RESOURCE)
            && (!$picker || $this->authorization->isAllowed(OnInsert::ADMIN_RESOURCE));
    }

    public function canDelete(string $path): bool
    {
        $folder = $this->resolve($path);

        return $folder !== null && $this->deletion->canDelete($folder);
    }

    public function revision(mixed $path): ?string
    {
        $folder = $this->resolve($path);

        return $folder === null ? null : $this->deletion->revision($folder);
    }

    /**
     * @return array{revision: string, files: int, folders: int}|null
     */
    public function inspect(mixed $path): ?array
    {
        $folder = $this->resolve($path);

        return $folder === null ? null : $this->deletion->inspect($folder);
    }

    private function resolve(mixed $path): ?string
    {
        if (!is_string($path) || $path === '' || strlen($path) > 1024 || trim($path, '/') !== $path
            || str_contains($path, '\\') || preg_match('~(?:^|/)\.{1,2}(?:/|$)|//|[\x00-\x1f]~', $path)
        ) {
            return null;
        }
        try {
            return $this->excluded->execute($path) ? null : $this->folders->root() . '/' . $path;
        } catch (LocalizedException | \InvalidArgumentException) {
            return null;
        }
    }
}
