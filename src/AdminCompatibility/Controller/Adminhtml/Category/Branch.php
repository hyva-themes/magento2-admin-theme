<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Controller\Adminhtml\Category;

use Magento\Catalog\Controller\Adminhtml\Category;
use Magento\Catalog\Model\Category as CategoryModel;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Result\Layout;

class Branch extends Category implements HttpGetActionInterface
{
    public function execute(): ResultInterface
    {
        $request = $this->getRequest();
        $id = filter_var($request->getParam('id'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => CategoryModel::TREE_ROOT_ID, 'max_range' => 4294967295],
        ]);
        $store = filter_var($request->getParam('store', '0'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0],
        ]);
        if ($id === false || $store === false || $request->getParam('store_id') !== null
            || ($id === CategoryModel::TREE_ROOT_ID && ($store || $request->getParam('tree_all') !== '1'))
        ) {
            return $this->notFound();
        }

        try {
            $category = $this->_initCategory();
        } catch (NoSuchEntityException) {
            return $this->notFound();
        }
        if (!$category || (int) $category->getId() !== $id || (int) $category->getStoreId() !== $store) {
            return $this->notFound();
        }

        /** @var Layout $result */
        $result = $this->resultFactory->create(ResultFactory::TYPE_LAYOUT);
        return $result->setHeader('Cache-Control', 'private, no-store', true)
            ->setHeader('Content-Type', 'text/html; charset=UTF-8', true)
            ->addHandle('hyva_admin_config_category_branch');
    }

    private function notFound(): ResultInterface
    {
        return $this->resultFactory->create(ResultFactory::TYPE_RAW)
            ->setHeader('Cache-Control', 'private, no-store', true)
            ->setHttpResponseCode(404);
    }
}
