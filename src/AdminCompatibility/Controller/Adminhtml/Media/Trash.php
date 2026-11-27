<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Controller\Adminhtml\Media;

use Hyva\AdminCompatibility\Model\MediaGallery\Trash as MediaTrash;
use Magento\Backend\App\Action;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\MediaContentApi\Model\Config;
use Magento\MediaGalleryUi\Controller\Adminhtml\Image\Delete;
use Magento\MediaGalleryUi\Controller\Adminhtml\Media\Index;
use Psr\Log\LoggerInterface;

class Trash extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = Delete::ADMIN_RESOURCE;

    public function __construct(
        Action\Context $context,
        private readonly Session $session,
        private readonly Config $gallery,
        private readonly MediaTrash $trash,
        private readonly JsonFactory $json,
        private readonly LoggerInterface $logger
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
        $request = $this->getRequest();
        $userId = (int) $this->session->getUser()?->getId();
        $restore = $request->getPostValue('restore_id');
        $ids = $request->getPostValue('ids');
        try {
            if ($this->isId($restore) && $ids === null) {
                $this->trash->restore($userId, (int) $restore);
                $message = __('The image was restored.');
            } elseif ($restore === null && is_array($ids) && $ids && array_is_list($ids)
                && count($ids) <= MediaTrash::MAX_SELECTION && count(array_filter($ids, [$this, 'isId'])) === count($ids)
            ) {
                $ids = array_values(array_unique(array_map('intval', $ids)));
                $this->trash->move($userId, $ids);
                $message = __('%1 image(s) moved to Trash.', count($ids));
            } else {
                return $result->setHttpResponseCode(400)->setData([
                    'success' => false,
                    'message' => __('Select up to %1 images and try again.', MediaTrash::MAX_SELECTION),
                ]);
            }

            return $result->setData(['success' => true, 'message' => $message]);
        } catch (LocalizedException $exception) {
            return $result->setHttpResponseCode(409)->setData(['success' => false, 'message' => $exception->getMessage()]);
        } catch (\Throwable $error) {
            $this->logger->error('The admin media trash request failed', ['exception' => $error]);

            return $result->setHttpResponseCode(500)->setData([
                'success' => false,
                'message' => __('The request could not be completed. Refresh the gallery and try again.'),
            ]);
        }
    }

    private function isId(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[1-9][0-9]{0,9}\z/', $value) === 1
            && (int) $value <= 4294967295;
    }
}
