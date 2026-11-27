<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Observer;

use Hyva\AdminCompatibility\Model\Category\Assignments;
use Hyva\AdminCompatibility\Model\Category\DraftContext;
use Magento\Catalog\Model\Category;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\LocalizedException;

class ValidateScopedCategoryAssignments implements ObserverInterface
{
    public function __construct(private readonly Assignments $assignments)
    {
    }

    public function execute(Observer $observer): void
    {
        $request = $observer->getEvent()->getRequest();
        $category = $observer->getEvent()->getCategory();
        if (!$request instanceof Http || !$category instanceof Category
            || $request->getQuery(DraftContext::SUBMIT) !== '1'
        ) {
            return;
        }

        $post = $request->getPostValue();
        $store = filter_var($request->getParam('store', '0'), FILTER_VALIDATE_INT);
        if (!array_key_exists('category_products', $post)
            || ($store === 0 && in_array($post['store_id'] ?? null, [0, '0'], true))
        ) {
            return;
        }

        $target = DraftContext::fromPost($post);
        if (empty($target['id']) || empty($target['store'])
            || $target['id'] !== filter_var($request->getParam('id'), FILTER_VALIDATE_INT)
            || $target['id'] !== (int) $category->getId()
            || $target['store'] !== $store || $target['store'] !== (int) $category->getStoreId()
            || !$this->assignments->validateScopedSave($category, $post['category_products'])
        ) {
            throw new LocalizedException(__('Some product assignments are unavailable in this store view.'));
        }
    }
}
