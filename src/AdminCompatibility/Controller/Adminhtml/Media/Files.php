<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Controller\Adminhtml\Media;

use Hyva\AdminCompatibility\Model\MediaGallery\FilesystemFolderDeletion;
use Hyva\AdminCompatibility\Model\MediaGallery\FilesystemFolders;
use Hyva\AdminCompatibility\Model\MediaGallery\FilesystemImageOrder;
use Hyva\AdminCompatibility\Model\MediaGallery\FilesystemImagePage;
use Hyva\AdminCompatibility\Model\MediaGallery\FilesystemImages;
use Magento\Backend\App\Action;
use Magento\Backend\Model\UrlInterface;
use Magento\Cms\Controller\Adminhtml\Wysiwyg\Images as MediaStorage;
use Magento\Cms\Controller\Adminhtml\Wysiwyg\Images\DeleteFiles;
use Magento\Cms\Controller\Adminhtml\Wysiwyg\Images\DeleteFolder;
use Magento\Cms\Controller\Adminhtml\Wysiwyg\Images\OnInsert;
use Magento\Cms\Helper\Wysiwyg\Images;
use Magento\Cms\Model\Wysiwyg\Images\Storage;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Theme\Helper\Storage as StorageTree;

class Files extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = MediaStorage::ADMIN_RESOURCE;
    public function __construct(
        Action\Context $context,
        private readonly File $fileDriver,
        private readonly Images $images,
        private readonly Storage $storage,
        private readonly FilesystemFolders $directories,
        private readonly FilesystemFolderDeletion $folderDeletion,
        private readonly FilesystemImages $files,
        private readonly UrlInterface $urls,
        private readonly JsonFactory $json,
        private readonly FilesystemImageOrder $order,
        private readonly FilesystemImagePage $pages
    ) {
        parent::__construct($context);
    }

    protected function _isAllowed(): bool
    {
        return parent::_isAllowed() && $this->_authorization->isAllowed(OnInsert::ADMIN_RESOURCE);
    }

    public function execute(): Json
    {
        $result = $this->json->create()->setHeader('Cache-Control', 'private, no-store', true);
        $request = $this->getRequest();
        $nodeParam = $this->images->getTreeNodeName();
        $node = $request->getParam($nodeParam, StorageTree::NODE_ROOT);
        $search = $request->getParam('search', '');
        $page = $request->getParam('page', '1');
        $sort = $request->getParam('sort');
        $foldersOnly = $request->getParam('folders_only') === '1';
        $pageSize = $this->pages->size($request->getParam('page_size'));
        if ($pageSize === null || !$this->directories->isNode($node) || !is_string($search) || strlen($search) > 255
            || !is_string($page) || !preg_match('/\A[1-9][0-9]{0,5}\z/', $page)
            || $request->getParam('current_tree_path') !== null || ($sort !== null && !$this->order->isOrder($sort))
        ) {
            return $result->setHttpResponseCode(400)->setData([]);
        }

        try {
            $path = $this->directories->resolve($node);
            if ($path === null) {
                return $result->setHttpResponseCode(404)->setData([]);
            }
            $writable = $this->directories->writablePath($node) !== null;
            $canDeleteFolder = $writable && $this->_authorization->isAllowed(DeleteFolder::ADMIN_RESOURCE)
                && $this->folderDeletion->canDelete($path);
            if ($request->getParam('folder_delete') === '1') {
                if (!$this->_authorization->isAllowed(DeleteFolder::ADMIN_RESOURCE)) {
                    return $result->setHttpResponseCode(403)->setData([]);
                }
                $revision = $canDeleteFolder ? $this->folderDeletion->revision($path) : null;

                return $revision === null
                    ? $result->setHttpResponseCode(409)->setData(['message' => __('This folder cannot be deleted from the picker.')])
                    : $result->setData(['revision' => $revision]);
            }

            $parent = $this->fileDriver->getParentDirectory(rtrim($path, '/'));
            $folders = [];
            foreach ($this->storage->getDirsCollection($path) as $directory) {
                $filename = $directory->getFilename();
                if ($this->directories->contains($filename)) {
                    $folders[] = ['id' => $this->images->convertPathToId($filename), 'title' => $directory->getBasename()];
                }
            }
            $ancestors = [];
            $root = $this->directories->root();
            $ancestor = $parent;
            while ($node !== StorageTree::NODE_ROOT && $ancestor !== $root && $this->directories->contains($ancestor)) {
                $ancestors[] = [
                    'id' => $this->images->convertPathToId($ancestor),
                    'title' => (new \SplFileInfo($ancestor))->getFilename(),
                ];
                $ancestor = $this->fileDriver->getParentDirectory($ancestor);
            }
            $ancestors = array_reverse($ancestors);
            $folderData = [
                'directoryPath' => trim(
                    $this->images->getStorageRootSubpath() . '/' . substr($path, strlen($this->directories->root())),
                    '/'
                ),
                'folders' => $folders,
                'ancestors' => $ancestors,
                'canDeleteFolder' => $canDeleteFolder,
                'parent' => $node === StorageTree::NODE_ROOT ? null
                    : ($parent === $this->directories->root() ? StorageTree::NODE_ROOT : $this->images->convertPathToId($parent)),
            ];
            if ($foldersOnly) {
                return $result->setData($folderData);
            }

            $items = [];
            $search = trim($search);
            foreach ($this->storage->getFilesCollection($path, 'image') as $file) {
                $name = (string) $file->getName();
                if (!$file->getWidth() || !$file->getHeight()
                    || ($search !== '' && mb_stripos($name, $search) === false)
                    || !$this->directories->contains($file->getFilename())
                ) {
                    continue;
                }
                $items[] = $file;
            }
            if ($sort !== null) {
                $items = $this->order->sort($items, $sort);
            }
            $pageItems = $this->pages->slice($items, (int) $page, $pageSize);
            $canDelete = $writable && $this->_authorization->isAllowed(DeleteFiles::ADMIN_RESOURCE);

            return $result->setData($folderData + [
                'items' => array_map(fn (DataObject $file): array => [
                    'path' => (string) $file->getName(),
                    'encoded_id' => (string) $file->getId(),
                    'size' => (int) $file->getSize(),
                    'type' => (string) $file->getMimeType(),
                    'width' => (int) $file->getWidth(),
                    'height' => (int) $file->getHeight(),
                    'updated_at' => $file->getMtime() ? gmdate('Y-m-d H:i:s', (int) $file->getMtime()) : null,
                    'thumbnail_url' => $this->storage->getThumbnailUrl($file->getFilename(), true)
                        ?: $this->urls->getUrl('cms/wysiwyg_images/thumbnail', ['file' => $file->getId(), $nodeParam => $node]),
                ] + ($canDelete ? ['revision' => $this->files->revision($path, $file->getId())] : []), $pageItems['items']),
                'totalRecords' => count($items),
                'hasMore' => $pageItems['hasMore'],
            ]);
        } catch (LocalizedException | \InvalidArgumentException) {
            return $result->setHttpResponseCode(400)->setData([]);
        }
    }
}
