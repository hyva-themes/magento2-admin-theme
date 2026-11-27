<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\MediaGallery\FilesystemFolderDeletion;
use Hyva\AdminCompatibility\Model\MediaGallery\FilesystemFolders;
use Hyva\AdminCompatibility\Model\MediaGallery\FilesystemImages;
use Magento\Cms\Controller\Adminhtml\Wysiwyg\Images;
use Magento\Cms\Controller\Adminhtml\Wysiwyg\Images\DeleteFiles;
use Magento\Cms\Controller\Adminhtml\Wysiwyg\Images\DeleteFolder;
use Magento\Cms\Controller\Adminhtml\Wysiwyg\Images\NewFolder;
use Magento\Cms\Controller\Adminhtml\Wysiwyg\Images\OnInsert;
use Magento\Cms\Controller\Adminhtml\Wysiwyg\Images\Upload;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;

class FilesystemMediaWrite
{
    public const PICKER = 'hyva_admin_media_picker';

    public function __construct(
        private readonly FilesystemFolders $folders,
        private readonly FilesystemFolderDeletion $folderDeletion,
        private readonly FilesystemImages $images,
        private readonly AuthorizationInterface $authorization,
        private readonly JsonFactory $json
    ) {
    }

    public function aroundExecute(Upload|NewFolder|DeleteFiles|DeleteFolder $action, callable $proceed): ResultInterface
    {
        $request = $action->getRequest();
        if (!$request instanceof Http || !$request->isPost() || $request->getParam(self::PICKER) !== '1') {
            return $proceed();
        }

        $upload = $action instanceof Upload;
        if (!$this->authorization->isAllowed(Images::ADMIN_RESOURCE)
            || !$this->authorization->isAllowed(OnInsert::ADMIN_RESOURCE)
            || !$this->authorization->isAllowed($action::ADMIN_RESOURCE)
        ) {
            return $this->error($upload, __('You do not have permission for this action.'), 403);
        }

        $node = $request->getPostValue('node');
        $path = null;
        try {
            if ($this->folders->isNode($node)) {
                $path = $this->folders->writablePath($node);
            }
        } catch (LocalizedException | \InvalidArgumentException) {
            $path = null;
        }
        if ($path === null) {
            return $this->error($upload, __('Choose an available media folder and try again.'));
        }

        if ($action instanceof DeleteFolder) {
            return $this->deleteFolder($action, $request, $proceed, $node, $path);
        }

        $file = $revision = null;
        if ($upload) {
            $image = $request->getFiles('image');
            if ($request->getParam('type') !== 'image' || ($image !== null
                && (!is_array($image) || !is_string($image['name'] ?? null) || !is_string($image['tmp_name'] ?? null)))
            ) {
                return $this->error(true, __('Choose a supported image file.'));
            }
        } elseif ($action instanceof NewFolder) {
            $name = $request->getPostValue('name');
            if (!is_string($name) || !preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $name)) {
                return $this->error(false, __('Please rename the folder using only Latin letters, numbers, underscores and dashes.'));
            }
        } else {
            $files = $request->getPostValue('files');
            $revision = $request->getPostValue('media_revision');
            if (!is_array($files) || array_keys($files) !== [0] || !is_string($files[0])
                || !is_string($revision) || !preg_match('/\A[a-f0-9]{64}\z/', $revision)
            ) {
                return $this->error(false, __('Select one image to delete.'));
            }
            $file = $files[0];
            if ($this->images->revision($path, $file) !== $revision) {
                return $this->error(false, __('The image changed or is no longer available. Close this dialog and search again.'), 409);
            }
            $request->setParam('files', $files);
        }

        $session = $action->getStorage()->getSession();
        $hadPath = $session->hasData('current_path');
        $previous = $session->getCurrentPath();
        $session->setCurrentPath($path);
        try {
            $result = $proceed();
            if ($file !== null && $result instanceof Raw && $this->images->revision($path, $file) === $revision) {
                return $this->error(false, __('The image could not be deleted.'));
            }

            return $result;
        } finally {
            if ($hadPath) {
                $session->setCurrentPath($previous);
            } else {
                $session->unsCurrentPath();
            }
        }
    }

    private function deleteFolder(
        DeleteFolder $action,
        Http $request,
        callable $proceed,
        string $node,
        string $path
    ): ResultInterface {
        $revision = $request->getPostValue('media_revision');
        if ($request->getParam('node') !== $node || $request->getParam('current_tree_path') !== null
            || !is_string($revision) || !preg_match('/\A[a-f0-9]{64}\z/', $revision)
            || !$this->folderDeletion->canDelete($path)
        ) {
            return $this->error(false, __('Choose a removable media folder and try again.'));
        }
        $current = $this->folderDeletion->revision($path);
        if ($current === null || !hash_equals($current, $revision)) {
            return $this->error(false, __('The folder changed or is no longer available. Close this dialog and check again.'), 409);
        }

        try {
            $request->setParam('node', $node);
            $resolved = $action->getStorage()->getCmsWysiwygImages()->getCurrentPath();
        } catch (LocalizedException) {
            $resolved = null;
        }
        if ($resolved !== $path) {
            return $this->error(false, __('Choose a removable media folder and try again.'));
        }

        return $proceed();
    }

    private function error(bool $upload, Phrase $message, int $status = 400): Json
    {
        return $this->json->create()->setHttpResponseCode($status)->setData($upload
            ? ['error' => (string) $message, 'errorcode' => 0] : ['error' => true, 'message' => (string) $message]);
    }
}
