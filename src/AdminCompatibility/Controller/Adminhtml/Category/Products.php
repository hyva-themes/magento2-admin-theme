<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Controller\Adminhtml\Category;

use Hyva\AdminCompatibility\Model\Category\Assignments;
use Magento\Backend\App\Action\Context;
use Magento\Catalog\Controller\Adminhtml\Category;
use Magento\Catalog\Model\Category as CategoryModel;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\NoSuchEntityException;

class Products extends Category implements HttpPostActionInterface
{
    public function __construct(
        Context $context,
        private readonly Assignments $assignments,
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
        $target = $id ?? $parent;
        $store = filter_var($request->getParam('store', '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $submittedStore = filter_var($request->getParam('store_id', $store), FILTER_VALIDATE_INT);
        $input = $request instanceof Http ? $this->assignments->input($request) : null;
        if ($input === null || !is_string($target) || !preg_match('/\A[0-9]{1,10}\z/', $target)
            || (int) $target < CategoryModel::TREE_ROOT_ID || (int) $target > 4294967295
            || ($id !== null && ($parent !== null || (int) $id === CategoryModel::TREE_ROOT_ID))
            || $store === false || $submittedStore !== $store || ($parent !== null && $store !== 0)
            || $request->getParam('entity_id') !== null
        ) {
            return $result->setHttpResponseCode(400)->setData([]);
        }
        try {
            if ($parent !== null && !$this->canReadParent($request, (int) $parent)) {
                return $result->setHttpResponseCode(404)->setData([]);
            }
            $category = $this->_initCategory();
        } catch (NoSuchEntityException) {
            $category = false;
        }
        if (!$category || (int) $category->getId() !== (int) $id || (int) $category->getStoreId() !== (int) $store
            || $category->isReadonly() || $category->getProductsReadonly()
        ) {
            return $result->setHttpResponseCode(404)->setData([]);
        }
        if ($parent !== null) {
            $category->setParentId((int) $parent);
        }
        $data = $this->assignments->read($category, $request, $input);
        return $data === null ? $result->setHttpResponseCode(409)->setData([]) : $result->setData($data);
    }

    private function canReadParent(Http $request, int $parent): bool
    {
        $request->setParam('id', (string) $parent);
        try {
            $category = $this->_initCategory();
            return $category && (int) $category->getId() === $parent && !$category->isReadonly();
        } finally {
            $request->setParam('id', null);
        }
    }
}
