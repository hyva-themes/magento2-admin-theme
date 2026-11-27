<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Controller\Adminhtml\Media;

use Hyva\AdminCompatibility\Model\MediaGallery\UserActivity;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\MediaContentApi\Model\Config;
use Magento\MediaGalleryUi\Controller\Adminhtml\Media\Index;

class Activity extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = Index::ADMIN_RESOURCE;

    public function __construct(
        Action\Context $context,
        private readonly UserActivity $activity,
        private readonly Config $gallery,
        private readonly JsonFactory $json
    ) {
        parent::__construct($context);
    }

    protected function _isAllowed(): bool
    {
        return parent::_isAllowed() && $this->gallery->isEnabled();
    }

    public function execute(): Json
    {
        $result = $this->json->create()->setHeader('Cache-Control', 'private, no-store', true);
        $request = $this->getRequest();
        $type = $request->getPostValue('type');
        $value = $request->getPostValue('value');
        $add = $request->getPostValue('add', '1');
        $valid = match ($type) {
            'favourites', 'recents' => is_string($value) && preg_match('/\A[1-9][0-9]{0,9}\z/', $value)
                && (int) $value <= 4294967295,
            'folders' => is_string($value) && $value !== '' && strlen($value) <= 1024
                && trim($value, '/') === $value
                && !preg_match('~(?:^|/)\.{1,2}(?:/|$)|//|[\\\\\x00-\x1f\x7f]~', $value),
            default => false,
        };
        if (!$valid || !in_array($add, ['0', '1'], true)) {
            return $result->setHttpResponseCode(400)->setData(['success' => false]);
        }

        try {
            $states = $this->activity->save($type, $type === 'folders' ? $value : (int) $value, $add === '1');

            return $result->setData(['success' => true, 'activity' => $states]);
        } catch (LocalizedException $exception) {
            return $result->setHttpResponseCode(409)->setData(['success' => false, 'message' => $exception->getMessage()]);
        }
    }
}
