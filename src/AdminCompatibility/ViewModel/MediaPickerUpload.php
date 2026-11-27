<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Hyva\AdminCompatibility\Plugin\FilesystemMediaWrite;
use Magento\Backend\Model\UrlInterface;
use Magento\Cms\Controller\Adminhtml\Wysiwyg\Images\NewFolder as CreateStorageFolder;
use Magento\Cms\Controller\Adminhtml\Wysiwyg\Images\Upload as UploadToStorage;
use Magento\Cms\Model\Wysiwyg\Images\Storage;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\File\Size;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\MediaGalleryUi\Controller\Adminhtml\Directories\Create as CreateDirectory;
use Magento\MediaGalleryUi\Controller\Adminhtml\Directories\GetTree;
use Magento\MediaGalleryUi\Controller\Adminhtml\Image\Upload;
use Magento\MediaGalleryUi\Ui\Component\ImageUploader;
use Psr\Log\LoggerInterface;

class MediaPickerUpload implements ArgumentInterface
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly UiComponentFactory $components,
        private readonly UrlInterface $urls,
        private readonly LoggerInterface $logger,
        private readonly Storage $storage,
        private readonly Size $size
    ) {
    }

    public function getMaxFileSize(): int
    {
        return (int) $this->size->getMaxFileSize();
    }

    public function getConfig(): ?array
    {
        $upload = $this->authorization->isAllowed(Upload::ADMIN_RESOURCE);
        $create = $this->authorization->isAllowed(CreateDirectory::ADMIN_RESOURCE);
        if ((!$upload && !$create) || !$this->authorization->isAllowed(GetTree::ADMIN_RESOURCE)) {
            return null;
        }

        $directories = [
            'directoryUrl' => $this->urls->getUrl('media_gallery/directories/getTree'),
            'createUrl' => $create ? $this->urls->getUrl('media_gallery/directories/create') : '',
        ];
        if (!$upload) {
            return $directories + ['url' => '', 'extensions' => [], 'maxSize' => 0];
        }

        try {
            $listing = $this->components->create('media_gallery_listing');
            $uploader = $listing->getChildComponents()['media_gallery_image_uploader'] ?? null;
            if (!$uploader instanceof ImageUploader) {
                return null;
            }
            $uploader->prepare();
            $settings = $uploader->getData('config');
            $extensions = $settings['allowedExtensions'] ?? null;
            if (!is_string($settings['imageUploadUrl'] ?? null) || !is_numeric($settings['maxFileSize'] ?? null)
                || !is_string($extensions) || !preg_match('/\A[a-zA-Z0-9]+(?:\s+[a-zA-Z0-9]+)*\z/', $extensions)
            ) {
                return null;
            }

            return $directories + [
                'url' => $settings['imageUploadUrl'],
                'extensions' => preg_split('/\s+/', strtolower($extensions)),
                'maxSize' => (int) $settings['maxFileSize'],
            ];
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot prepare the Media Gallery upload.', ['exception' => $error]);
            return null;
        }
    }

    public function getFilesystemConfig(): ?array
    {
        $upload = $this->authorization->isAllowed(UploadToStorage::ADMIN_RESOURCE);
        $create = $this->authorization->isAllowed(CreateStorageFolder::ADMIN_RESOURCE);
        if (!$upload && !$create) {
            return null;
        }
        $params = [FilesystemMediaWrite::PICKER => '1'];

        return [
            'filesystem' => true,
            'url' => $upload ? $this->urls->getUrl('cms/wysiwyg_images/upload', ['type' => 'image'] + $params) : '',
            'createUrl' => $create ? $this->urls->getUrl('cms/wysiwyg_images/newFolder', $params) : '',
            'extensions' => array_map('strtolower', $this->storage->getAllowedExtensions('image')),
            'maxSize' => $this->getMaxFileSize(),
        ];
    }
}
