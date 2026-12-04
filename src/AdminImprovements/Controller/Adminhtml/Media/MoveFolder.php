<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Controller\Adminhtml\Media;

use Hyva\AdminImprovements\Model\MediaGallery\MediaMove;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\MediaContentApi\Model\Config;
use Magento\MediaGalleryUi\Controller\Adminhtml\Directories\Create;
use Magento\MediaGalleryUi\Controller\Adminhtml\Directories\Delete;
use Magento\MediaGalleryUi\Controller\Adminhtml\Media\Index;
use Psr\Log\LoggerInterface;

/**
 * Moves (targetParent) or renames (name) a gallery folder. Moving a folder creates one and removes another, so it
 * takes both folder rights on top of gallery access. POST with a form key only (the backend action checks it).
 */
class MoveFolder extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = Delete::ADMIN_RESOURCE;

    public function __construct(
        Action\Context $context,
        private readonly JsonFactory $json,
        private readonly MediaMove $move,
        private readonly Config $gallery,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    protected function _isAllowed(): bool
    {
        return parent::_isAllowed() && $this->gallery->isEnabled()
            && $this->_authorization->isAllowed(Index::ADMIN_RESOURCE)
            && $this->_authorization->isAllowed(Create::ADMIN_RESOURCE);
    }

    public function execute(): Json
    {
        $request = $this->getRequest();
        $source = $request->getPostValue('source');
        $parent = $request->getPostValue('targetParent', '');
        $name = $request->getPostValue('name');
        $result = $this->json->create()->setHeader('Cache-Control', 'private, no-store', true);
        if (!is_string($source) || !is_string($parent) || ($name !== null && !is_string($name))) {
            return $result->setHttpResponseCode(400)->setData([
                'success' => false, 'message' => __('Choose a valid media folder and destination.'),
            ]);
        }

        try {
            $path = $this->move->moveFolder($source, $parent, $name);
        } catch (LocalizedException $exception) {
            return $result->setHttpResponseCode(409)->setData(['success' => false, 'message' => $exception->getMessage()]);
        } catch (\Exception $exception) {
            $this->logger->error('Could not move a media gallery folder.', ['exception' => $exception]);
            return $result->setHttpResponseCode(500)->setData([
                'success' => false, 'message' => __('The folder could not be moved. Refresh the gallery and try again.'),
            ]);
        }

        return $result->setData([
            'success' => true,
            'path' => $path,
            'message' => $name === null ? __('Folder moved to "%1".', $path) : __('Folder renamed to "%1".', $path),
        ]);
    }
}
