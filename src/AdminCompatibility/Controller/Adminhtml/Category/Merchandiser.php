<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Controller\Adminhtml\Category;

use Hyva\AdminCompatibility\Model\Category\VisualMerchandiser;
use Magento\Backend\App\Action\Context;
use Magento\Catalog\Controller\Adminhtml\Category;
use Magento\Catalog\Model\Category as CategoryModel;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;

/**
 * One page of the products in Visual Merchandiser order for the native category editor. Order changes are written
 * by Magento's own merchandiser/position/save; this action only reads them back through Magento's collection.
 */
class Merchandiser extends Category implements HttpPostActionInterface
{
    public function __construct(
        Context $context,
        private readonly VisualMerchandiser $merchandiser,
        private readonly StoreManagerInterface $stores,
        private readonly JsonFactory $jsonFactory
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create();
        $result->setHeader('Cache-Control', 'private, no-store', true);
        $request = $this->getRequest();
        $id = $request->getParam('id');
        $parent = $request->getParam('parent');
        $store = filter_var($request->getParam('store', '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $key = $request->getPostValue(VisualMerchandiser::CACHE_KEY);
        $page = filter_var($request->getPostValue('page', '1'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]);
        $limit = filter_var($request->getPostValue('limit', '20'), FILTER_VALIDATE_INT);
        $target = $id ?? $parent;
        if (!$this->merchandiser->isAvailable() || !VisualMerchandiser::isCacheKey($key) || $page === false
            || !in_array($limit, VisualMerchandiser::PAGE_SIZES, true) || $store === false
            || !is_string($target) || !preg_match('/\A[0-9]{1,10}\z/', $target)
            || (int) $target < CategoryModel::TREE_ROOT_ID || ($id !== null && $parent !== null)
            || ($parent !== null && $store !== 0) || $request->getParam('entity_id') !== null
        ) {
            return $result->setHttpResponseCode(400)->setData([]);
        }
        try {
            if ($parent !== null) {
                $request->setParam('id', (string) $parent);
                $parentCategory = $this->_initCategory();
                $request->setParam('id', null);
                if (!$parentCategory || (int) $parentCategory->getId() !== (int) $parent || $parentCategory->isReadonly()) {
                    return $result->setHttpResponseCode(404)->setData([]);
                }
                $category = null;
            } else {
                $category = $this->_initCategory();
                if (!$category || (int) $category->getId() !== (int) $id || (int) $category->getStoreId() !== $store
                    || $category->isReadonly() || $category->getProductsReadonly()
                ) {
                    return $result->setHttpResponseCode(404)->setData([]);
                }
            }
            // Magento's merchandiser grid reads the products of the store view it shows.
            $this->stores->setCurrentStore($this->stores->getStore($store)->getCode());
        } catch (NoSuchEntityException) {
            return $result->setHttpResponseCode(404)->setData([]);
        }

        return $result->setData($this->merchandiser->read($category ? (int) $category->getId() : 0, $store, $key, $page, $limit));
    }
}
