<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Controller\Adminhtml\Media;

use Hyva\AdminCompatibility\Model\MediaGallery\Trash;
use Magento\Backend\App\Action;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\MediaContentApi\Model\Config;
use Magento\MediaGalleryUi\Controller\Adminhtml\Image\Delete;
use Magento\MediaGalleryUi\Controller\Adminhtml\Media\Index;

class TrashItems extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = Delete::ADMIN_RESOURCE;

    public function __construct(
        Action\Context $context,
        private readonly Session $session,
        private readonly Config $gallery,
        private readonly Trash $trash,
        private readonly JsonFactory $json
    ) {
        parent::__construct($context);
    }

    protected function _isAllowed(): bool
    {
        return parent::_isAllowed() && $this->_authorization->isAllowed(Index::ADMIN_RESOURCE)
            && $this->gallery->isEnabled();
    }

    public function execute(): Json
    {
        $result = $this->json->create()->setHeader('Cache-Control', 'private, no-store', true);
        $page = $this->getRequest()->getParam('page', '1');
        if (!is_string($page) || !preg_match('/\A[1-9][0-9]{0,4}\z/', $page)) {
            return $result->setHttpResponseCode(400)->setData(['success' => false]);
        }

        $userId = (int) $this->session->getUser()?->getId();

        return $result->setData(['success' => true] + $this->trash->getPage($userId, (int) $page));
    }
}
