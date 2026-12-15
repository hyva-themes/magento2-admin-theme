<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Hyva\AdminCompatibility\Plugin\EnhancedMediaFolderDelete;
use Hyva\AdminCompatibility\Plugin\FilesystemMediaWrite;
use Magento\Backend\Model\UrlInterface;
use Magento\Cms\Controller\Adminhtml\Wysiwyg\Images as MediaStorage;
use Magento\Cms\Controller\Adminhtml\Wysiwyg\Images\DeleteFiles;
use Magento\Cms\Controller\Adminhtml\Wysiwyg\Images\DeleteFolder;
use Magento\Cms\Controller\Adminhtml\Wysiwyg\Images\OnInsert as InsertFromStorage;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\UrlInterface as FrameworkUrl;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\MediaContentApi\Model\Config;
use Magento\MediaGalleryUi\Controller\Adminhtml\Directories\Delete as DeleteDirectory;
use Magento\MediaGalleryUi\Controller\Adminhtml\Directories\GetTree;
use Magento\MediaGalleryUi\Controller\Adminhtml\Image\Delete;
use Magento\MediaGalleryUi\Controller\Adminhtml\Image\Details;
use Magento\MediaGalleryUi\Controller\Adminhtml\Image\OnInsert;
use Magento\MediaGalleryUi\Controller\Adminhtml\Media\Index;
use Magento\Store\Model\StoreManagerInterface;

class MediaPicker implements ArgumentInterface
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly Manager $modules,
        private readonly ObjectManagerInterface $objects,
        private readonly StoreManagerInterface $stores,
        private readonly UrlInterface $urls
    ) {
    }

    public function getMediaUrl(?int $storeId = null): string
    {
        return $this->stores->getStore($storeId)->getBaseUrl(FrameworkUrl::URL_TYPE_MEDIA);
    }

    public function getStoreId(mixed $value): ?int
    {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/\A[1-9][0-9]{0,9}\z/', (string) $value)) {
            return null;
        }
        try {
            return (int) $this->stores->getStore((int) $value)->getId();
        } catch (NoSuchEntityException) {
            return null;
        }
    }

    public function getConfig(?int $storeId = null): ?array
    {
        $params = $storeId ? ['store' => $storeId] : [];
        // The shell builds this view model on every page, and the Media Gallery modules are often removed with a
        // composer replace: their config is read only when they are enabled; otherwise the picker uses file storage.
        if (!$this->modules->isEnabled('Magento_MediaGalleryUi') || !$this->objects->get(Config::class)->isEnabled()) {
            return $this->authorization->isAllowed(MediaStorage::ADMIN_RESOURCE)
                && $this->authorization->isAllowed(InsertFromStorage::ADMIN_RESOURCE) ? [
                'filesystem' => true,
                'mediaUrl' => $this->getMediaUrl(),
                'listingUrl' => $this->urls->getUrl('hyva_admin_config/media/files'),
                'insertUrl' => $this->urls->getUrl('cms/wysiwyg_images/onInsert', $params),
                'deleteUrl' => $this->authorization->isAllowed(DeleteFiles::ADMIN_RESOURCE)
                    ? $this->urls->getUrl('cms/wysiwyg_images/deleteFiles', [FilesystemMediaWrite::PICKER => '1']) : '',
                'deleteFolderUrl' => $this->authorization->isAllowed(DeleteFolder::ADMIN_RESOURCE)
                    ? $this->urls->getUrl('cms/wysiwyg_images/deleteFolder', [FilesystemMediaWrite::PICKER => '1']) : '',
            ] : null;
        }

        $details = $this->authorization->isAllowed(Details::ADMIN_RESOURCE);
        $delete = $details && $this->authorization->isAllowed(Delete::ADMIN_RESOURCE);
        $directories = $this->authorization->isAllowed(GetTree::ADMIN_RESOURCE);
        $deleteFolder = $directories && $this->authorization->isAllowed(DeleteDirectory::ADMIN_RESOURCE);
        return $this->authorization->isAllowed(Index::ADMIN_RESOURCE)
            && $this->authorization->isAllowed(OnInsert::ADMIN_RESOURCE) ? [
            'galleryStoreId' => (int) $this->stores->getStore()->getId(),
            'mediaUrl' => $this->getMediaUrl(),
            'listingUrl' => $this->urls->getUrl('mui/index/render'),
            'directoryUrl' => $directories ? $this->urls->getUrl('media_gallery/directories/getTree') : '',
            'insertUrl' => $this->urls->getUrl('media_gallery/image/oninsert', $params),
            'details' => $details,
            'deleteUrl' => $delete ? $this->urls->getUrl('media_gallery/image/delete') : '',
            'deleteUsageUrl' => $delete ? $this->urls->getUrl('media_gallery/image/details') : '',
            'deleteFolderUrl' => $deleteFolder
                ? $this->urls->getUrl('media_gallery/directories/delete', [EnhancedMediaFolderDelete::PICKER => '1']) : '',
            'folderCheckUrl' => $deleteFolder ? $this->urls->getUrl('hyva_admin_config/media/folderCheck') : '',
        ] : null;
    }
}
