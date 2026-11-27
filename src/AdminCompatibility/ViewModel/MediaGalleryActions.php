<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Hyva\AdminCompatibility\Api\MediaGalleryActionsProviderInterface;
use Hyva\AdminCompatibility\Model\MediaGallery\EnhancedFolderDeletion;
use Hyva\AdminCompatibility\Model\MediaGallery\TrashStorage;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\File\Size;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\MediaGalleryUi\Controller\Adminhtml\Directories\Create as CreateDirectory;
use Magento\MediaGalleryUi\Controller\Adminhtml\Directories\GetTree;
use Magento\MediaGalleryUi\Controller\Adminhtml\Image\Delete as DeleteAsset;
use Magento\MediaGalleryUi\Controller\Adminhtml\Image\Upload;

class MediaGalleryActions implements ArgumentInterface
{
    public const SELECTION_ACTIONS = ['delete-assets', 'add-keywords', 'move-assets', 'rename-asset', 'trash-assets'];

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $url,
        private readonly Size $size,
        private readonly EnhancedFolderDeletion $folderDeletion,
        private readonly TrashStorage $trash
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
        if ($folder !== '' && $this->folderDeletion->isAllowed(false) && $this->folderDeletion->canDelete($folder)) {
            $urls['delete-folder'] = $this->url->getUrl(
                'media_gallery/directories/delete',
                [EnhancedFolderDeletion::GALLERY => '1']
            );
        }
        if (!$provider?->usesRecoverableDeletion() && $this->authorization->isAllowed(DeleteAsset::ADMIN_RESOURCE)) {
            $urls['delete-assets'] = $this->trash->isAvailable()
                ? $this->getTrashUrl() : $this->url->getUrl('media_gallery/image/delete');
        }

        return $urls + ($provider?->getUrls($folder, $roots) ?? []);
    }

    public function getTrashUrls(?MediaGalleryActionsProviderInterface $provider): array
    {
        if ($provider?->usesRecoverableDeletion() || !$this->trash->isAvailable()
            || !$this->authorization->isAllowed(DeleteAsset::ADMIN_RESOURCE)
        ) {
            return [];
        }

        return [
            'list' => $this->url->getUrl('hyva_admin_config/media/trashItems'),
            'restore' => $this->getTrashUrl(),
        ];
    }

    public function getActivityUrl(): string
    {
        return $this->url->getUrl('hyva_admin_config/media/activity');
    }

    private function getTrashUrl(): string
    {
        return $this->url->getUrl('hyva_admin_config/media/trash');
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

    public function getUploadLimit(): int
    {
        return (int) $this->size->getMaxFileSize();
    }
}
