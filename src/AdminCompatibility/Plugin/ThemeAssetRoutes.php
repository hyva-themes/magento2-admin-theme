<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Form\ThemeAssetDirectory;
use Magento\Theme\Controller\Adminhtml\System\Design\Wysiwyg\Files;
use Magento\Theme\Helper\Storage as StorageHelper;
use Magento\Theme\Model\Wysiwyg\Storage;
use Psr\Log\LoggerInterface;

class ThemeAssetRoutes
{
    private const ROUTE = 'adminhtml/system_design_wysiwyg_files/';

    public function __construct(
        private readonly ThemeAssetDirectory $directory,
        private readonly StorageHelper $helper,
        private readonly LoggerInterface $logger
    ) {
    }

    public function aroundExecute(Files $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        if (!in_array($request->getParam(ThemeAssetDirectory::PARAM), ['1', 1], true)) {
            return $proceed();
        }

        $mutation = $action instanceof Files\Upload || $action instanceof Files\NewFolder
            || $action instanceof Files\DeleteFiles || $action instanceof Files\DeleteFolder;
        try {
            if (!($mutation ? $request->isPost() : $request->isGet())
                || !$this->directory->select($request, $action instanceof Files\Upload)
            ) {
                $this->reject($action);
                return null;
            }
            $available = match (true) {
                $action instanceof Files\Upload => $this->directory->writable(),
                $action instanceof Files\NewFolder => $this->directory->writable()
                    && $this->directory->isFolderName($request->getPost('name')),
                $action instanceof Files\DeleteFiles => $this->supportsRemoval($request->getParam('files')),
                $action instanceof Files\DeleteFolder => $this->directory->allowFolderDeletion(),
                $action instanceof Files\OnInsert => $this->directory->file($request->getParam(StorageHelper::PARAM_FILENAME)) !== null,
                $action instanceof Files\PreviewImage => $this->supportsPreview($request->getParam('file')),
                $action instanceof Files\Contents => true,
                default => false,
            };
            if (!$available) {
                $this->reject($action);
                return null;
            }
            if ($action instanceof Files\Contents) {
                $this->respond($action, $this->listing($action));
                return null;
            }
        } catch (\Throwable $e) {
            $this->logger->debug('Cannot prepare virtual theme assets.', ['exception' => $e]);
            $this->reject($action);
            return null;
        }

        return $proceed();
    }

    public function aroundGetStorageRoot(StorageHelper $subject, callable $proceed): string
    {
        return $this->directory->root() ?: $proceed();
    }

    public function aroundGetCurrentPath(StorageHelper $subject, callable $proceed): string
    {
        return $this->directory->root() ? $this->directory->storagePath() : $proceed();
    }

    private function supportsRemoval(mixed $input): bool
    {
        $files = is_string($input) ? json_decode($input, true) : null;
        if (!is_array($files) || !array_is_list($files) || !$files) {
            return false;
        }
        foreach ($files as $token) {
            $file = $this->directory->file($token);
            if ($file === null || !$this->directory->allowRemoval($file)) {
                return false;
            }
        }
        return true;
    }

    private function supportsPreview(mixed $file): bool
    {
        return $this->helper->getStorageType() === Storage::TYPE_IMAGE && $this->directory->file($file, false) !== null
            && $this->directory->hasThumbnail($file);
    }

    private function listing(Files\Contents $action): array
    {
        // Initializing the stock helper creates the root for a theme without assets.
        $extensions = $this->helper->getAllowedExtensionsByType();
        $type = $this->helper->getStorageType();
        $params = $this->helper->getRequestParams() + [ThemeAssetDirectory::PARAM => 1];
        $entries = $this->directory->entries($extensions);
        foreach ($entries['files'] as &$file) {
            $name = $file['name'];
            $file['preview'] = $type === Storage::TYPE_IMAGE && $this->directory->hasThumbnail($name)
                ? $action->getUrl(self::ROUTE . 'previewImage', ['_query' => $params + ['file' => $name]]) : '';
        }
        unset($file);

        return $entries + [
            'breadcrumbs' => $this->directory->breadcrumbs(),
            'accept' => '.' . implode(',.', $extensions),
        ];
    }

    private function reject(Files $action): void
    {
        $action->getResponse()->setHttpResponseCode(404);
        $this->respond($action, ['error' => true, 'message' => (string) __('This theme asset is unavailable.')]);
    }

    private function respond(Files $action, array $data): void
    {
        $action->getResponse()->setHeader('Cache-Control', 'private, no-store', true);
        $action->getResponse()->representJson(json_encode($data, JSON_THROW_ON_ERROR));
    }
}
