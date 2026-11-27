<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\MediaGallery\EnhancedFolderDeletion;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\MediaGalleryUi\Controller\Adminhtml\Directories\Delete;

class EnhancedMediaFolderDelete
{
    public const PICKER = 'hyva_admin_media_picker';

    public function __construct(
        private readonly EnhancedFolderDeletion $folders,
        private readonly JsonFactory $json
    ) {
    }

    public function aroundExecute(Delete $action, callable $proceed): ResultInterface
    {
        $request = $action->getRequest();
        if (!$request instanceof Http || !$request->isPost()) {
            return $proceed();
        }
        $picker = $request->getParam(self::PICKER) === '1';
        if (!$picker && $request->getParam(EnhancedFolderDeletion::GALLERY) !== '1') {
            return $proceed();
        }
        if (!$this->folders->isAllowed($picker)) {
            return $this->json->create()->setHttpResponseCode(403)->setData([
                'success' => false, 'message' => __('You do not have permission for this action.'),
            ]);
        }

        $path = $request->getPostValue('path');
        $revision = $request->getPostValue('media_revision');
        $current = $request->getParam('path') === $path ? $this->folders->revision($path) : null;
        if ($current === null || !is_string($revision) || !hash_equals($current, $revision)) {
            return $this->json->create()->setHttpResponseCode(409)->setData([
                'success' => false,
                'message' => __('The folder changed or is no longer available. Close this dialog and check again.'),
            ]);
        }

        // Magento deletes indexed assets by prefix. Include the directory separator.
        $request->setParam('path', $path . '/');

        return $proceed();
    }
}
