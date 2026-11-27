<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Controller\Adminhtml\Media;

use Hyva\AdminCompatibility\Model\MediaGallery\EnhancedFolderDeletion;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\MediaGalleryUi\Controller\Adminhtml\Directories\Delete;

class FolderCheck extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = Delete::ADMIN_RESOURCE;

    public function __construct(
        Action\Context $context,
        private readonly EnhancedFolderDeletion $folders,
        private readonly JsonFactory $json
    ) {
        parent::__construct($context);
    }

    protected function _isAllowed(): bool
    {
        return $this->folders->isAllowed($this->getRequest()->getParam(EnhancedFolderDeletion::GALLERY) !== '1');
    }

    public function execute(): Json
    {
        $result = $this->json->create()->setHeader('Cache-Control', 'private, no-store', true);
        $revision = $this->folders->revision($this->getRequest()->getParam('path'));

        return $revision === null
            ? $result->setHttpResponseCode(409)->setData(['success' => false, 'message' => __('This media folder cannot be deleted.')])
            : $result->setData(['success' => true, 'revision' => $revision]);
    }
}
