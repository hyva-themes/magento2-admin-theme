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
use Magento\MediaGalleryUi\Controller\Adminhtml\Image\Delete;
use Magento\MediaGalleryUi\Controller\Adminhtml\Image\Upload;
use Magento\MediaGalleryUi\Controller\Adminhtml\Media\Index;
use Psr\Log\LoggerInterface;

/**
 * Moves gallery images into another folder. Moving takes the rights to add an image to the destination and to
 * remove it from where it was, on top of gallery access. POST with a form key only (the backend action checks it).
 */
class MoveAssets extends Action implements HttpPostActionInterface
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
            && $this->_authorization->isAllowed(Upload::ADMIN_RESOURCE);
    }

    public function execute(): Json
    {
        $result = $this->json->create()->setHeader('Cache-Control', 'private, no-store', true);
        $ids = $this->getRequest()->getPostValue('ids');
        $target = $this->getRequest()->getPostValue('target');
        if (!is_string($ids) || !preg_match('/\A[1-9][0-9]{0,9}(?:,[1-9][0-9]{0,9}){0,99}\z/', $ids) || !is_string($target)) {
            return $result->setHttpResponseCode(400)->setData([
                'success' => false, 'message' => __('Select up to %1 images and a destination folder.', MediaMove::MAX_ASSETS),
            ]);
        }

        try {
            ['moved' => $moved, 'skipped' => $skipped] = $this->move->moveAssets(explode(',', $ids), $target);
        } catch (LocalizedException $exception) {
            return $result->setHttpResponseCode(409)->setData(['success' => false, 'message' => $exception->getMessage()]);
        } catch (\Exception $exception) {
            $this->logger->error('Could not move media gallery images.', ['exception' => $exception]);
            return $result->setHttpResponseCode(500)->setData([
                'success' => false, 'message' => __('The images could not be moved. Refresh the gallery and try again.'),
            ]);
        }

        $message = __('%1 image(s) moved to "%2".', count($moved), $target)->render();
        if ($skipped) {
            $message .= ' ' . __('%1 skipped because the destination already has a file with that name: %2', count($skipped), implode(', ', $skipped))->render();
        }

        return $result->setData([
            'success' => true,
            'message' => $message,
            'moved' => $moved,
            'skipped' => $skipped,
        ]);
    }
}
