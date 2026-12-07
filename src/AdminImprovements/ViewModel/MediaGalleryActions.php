<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\ViewModel;

use Hyva\AdminImprovements\Api\MediaGalleryActionsProviderInterface;
use Hyva\AdminCompatibility\Model\MediaGallery\EnhancedFolderDeletion;
use Magento\Backend\Model\UrlInterface;
use Magento\Cms\Model\Wysiwyg\Images\Storage;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\File\Size;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\MediaGalleryUi\Controller\Adminhtml\Directories\Create as CreateDirectory;
use Magento\MediaGalleryUi\Controller\Adminhtml\Directories\Delete as DeleteDirectory;
use Magento\MediaGalleryUi\Controller\Adminhtml\Directories\GetTree;
use Magento\MediaGalleryUi\Controller\Adminhtml\Image\Delete as DeleteAsset;
use Magento\MediaGalleryUi\Controller\Adminhtml\Image\Upload;

class MediaGalleryActions implements ArgumentInterface
{
    public const SELECTION_ACTIONS = ['delete-assets', 'add-keywords', 'move-assets', 'rename-asset'];

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $url,
        private readonly Size $size,
        private readonly EnhancedFolderDeletion $folderDeletion,
        private readonly Storage $storage
    ) {
    }

    public function getUrls(string $folder, array $roots, ?MediaGalleryActionsProviderInterface $provider = null): array
    {
        $urls = [];
        if ($folder !== '' || $roots) {
            if ($this->authorization->isAllowed(Upload::ADMIN_RESOURCE)) {
                $urls['upload'] = $this->url->getUrl('media_gallery/image/upload', ['type' => 'image']);
            }
            if ($this->authorization->isAllowed(CreateDirectory::ADMIN_RESOURCE)) {
                $urls['create'] = $this->url->getUrl('media_gallery/directories/create');
            }
        }
        // Whether a given folder may go is checked when its dialog opens; the header button follows canDeleteFolder().
        if ($roots && $this->folderDeletion->isAllowed(false)) {
            $urls['delete-folder'] = $this->url->getUrl(
                'media_gallery/directories/delete',
                [EnhancedFolderDeletion::GALLERY => '1']
            );
        }
        if (!$provider?->usesRecoverableDeletion() && $this->authorization->isAllowed(DeleteAsset::ADMIN_RESOURCE)) {
            $urls['delete-assets'] = $this->url->getUrl('media_gallery/image/delete');
        }
        if ($roots) {
            if ($this->authorization->isAllowed(DeleteAsset::ADMIN_RESOURCE) && $this->authorization->isAllowed(Upload::ADMIN_RESOURCE)) {
                $urls['move-assets'] = $this->url->getUrl('hyva_admin_config/media/moveAssets');
            }
            if ($this->authorization->isAllowed(DeleteDirectory::ADMIN_RESOURCE)
                && $this->authorization->isAllowed(CreateDirectory::ADMIN_RESOURCE)
            ) {
                $urls['move-folder'] = $this->url->getUrl('hyva_admin_config/media/moveFolder');
                $urls['rename-folder'] = $urls['move-folder'];
            }
        }

        // An extension's own endpoints (for example Hyvä Commerce storage) take the place of the built-in ones.
        return array_replace($urls, $provider?->getUrls($folder, $roots) ?? []);
    }

    public function canDeleteFolder(string $folder): bool
    {
        return $folder !== '' && $this->folderDeletion->isAllowed(false) && $this->folderDeletion->canDelete($folder);
    }

    public function getDirectoriesUrl(): string
    {
        return $this->url->getUrl('media_gallery/directories/getTree');
    }

    public function getFolderCheckUrl(): string
    {
        return $this->url->getUrl('hyva_admin_config/media/folderCheck', [EnhancedFolderDeletion::GALLERY => '1']);
    }

    public function getDetailsUrl(): string
    {
        return $this->url->getUrl('media_gallery/image/details');
    }

    /**
     * The image extensions Magento's upload accepts, lower case: Mage-OS adds WebP and AVIF to the GIF, JPEG and PNG
     * of Magento Open Source and Adobe Commerce.
     *
     * @return list<string>
     */
    public function getUploadExtensions(): array
    {
        return array_values(array_unique(array_map(
            static fn (mixed $extension): string => strtolower((string) $extension),
            $this->storage->getAllowedExtensions('image')
        )));
    }

    /**
     * The upload extensions as a reader would name the formats, such as "JPG, PNG, GIF".
     */
    public function getUploadTypesLabel(): string
    {
        $labels = ['jpg' => 'JPG', 'jpeg' => 'JPG', 'webp' => 'WebP', 'avif' => 'AVIF'];

        return implode(', ', array_unique(array_map(
            static fn (string $extension): string => $labels[$extension] ?? strtoupper($extension),
            $this->getUploadExtensions()
        )));
    }

    public function getUploadLimit(): int
    {
        return (int) $this->size->getMaxFileSize();
    }
}
