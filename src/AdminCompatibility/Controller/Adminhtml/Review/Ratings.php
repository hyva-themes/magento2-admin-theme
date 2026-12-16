<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Controller\Adminhtml\Review;

use Hyva\AdminCompatibility\Model\Review\ReviewAccess;
use Hyva\AdminCompatibility\Model\Review\ReviewRatings;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\LayoutFactory;
use Magento\Review\Block\Adminhtml\Rating\Detailed;
use Magento\Review\Model\Review;
use Magento\Store\Model\System\Store;

class Ratings extends Action implements HttpGetActionInterface
{
    public function __construct(
        Action\Context $context,
        private readonly ReviewAccess $access,
        private readonly ObjectManagerInterface $objects,
        private readonly Store $stores,
        private readonly LayoutFactory $layouts,
        private readonly ReviewRatings $ratings,
        private readonly JsonFactory $json
    ) {
        parent::__construct($context);
    }

    protected function _isAllowed(): bool
    {
        return $this->access->canManageReviews();
    }

    public function execute(): Json
    {
        $result = $this->json->create()->setHeader('Cache-Control', 'private, no-store', true);
        $request = $this->getRequest();
        $reviewId = $request->getParam('id');
        if ($reviewId !== null) {
            $id = filter_var($reviewId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$id) {
                return $result->setHttpResponseCode(400)->setData([]);
            }
            $review = $this->objects->create(Review::class)->load($id);
            if (!$review->getId() || !$this->access->canEdit($review)) {
                return $result->setHttpResponseCode(403)->setData([]);
            }
        } elseif (!$this->access->canManageAll()) {
            return $result->setHttpResponseCode(403)->setData([]);
        }

        $stores = $request->getParam('stores', []);
        if (!is_array($stores) || count($stores) > 200) {
            return $result->setHttpResponseCode(400)->setData([]);
        }
        $allowed = array_map(static fn ($store): string => (string) $store->getId(), iterator_to_array($this->stores->getStoreCollection()));
        $allowed[] = '0';
        foreach ($stores as $store) {
            if ((!is_int($store) && !is_string($store)) || !in_array((string) $store, $allowed, true)) {
                return $result->setHttpResponseCode(400)->setData([]);
            }
        }
        $request->setParam('select_stores', null)->setParam('stores', array_values(array_unique($stores)))->setParam('ratings', null);

        $block = $this->layouts->create()->createBlock(Detailed::class)->setIndependentMode();
        $ratings = $this->ratings->translate($block);

        return $ratings === null ? $result->setHttpResponseCode(422)->setData([]) : $result->setData($ratings);
    }
}
