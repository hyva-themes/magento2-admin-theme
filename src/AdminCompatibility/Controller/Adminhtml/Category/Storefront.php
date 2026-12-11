<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Controller\Adminhtml\Category;

use Hyva\AdminCompatibility\Model\Category\Storefront as StorefrontLocation;
use Magento\Backend\App\Action;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;

/**
 * "View on storefront" in a category tree row's menu: sends the browser to the category's page in the store view
 * being edited (at the default scope, the first store view that uses its catalogue).
 */
class Storefront extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Catalog::categories';

    public function __construct(
        Action\Context $context,
        private readonly CategoryRepositoryInterface $categories,
        private readonly StorefrontLocation $storefront
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $id = filter_var($this->getRequest()->getParam('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 2]]);
        $store = filter_var($this->getRequest()->getParam('store', '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $location = null;
        if ($id !== false && $store !== false) {
            try {
                $category = $this->categories->get($id, $store ?: null);
                $location = $this->storefront->locate($id, (string) $category->getPath(), $store);
            } catch (NoSuchEntityException) {
                $location = null;
            }
        }
        if ($location === null) {
            return $this->resultFactory->create(ResultFactory::TYPE_RAW)->setHttpResponseCode(404)
                ->setContents((string) __('This category has no page on the storefront.'));
        }

        return $this->resultFactory->create(ResultFactory::TYPE_REDIRECT)->setUrl($location['url']);
    }
}
