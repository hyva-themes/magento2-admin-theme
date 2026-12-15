<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Customer\Activity;
use Hyva\AdminCompatibility\Model\Customer\ItemConfiguration;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Customer\Controller\Adminhtml\Index\Cart;
use Magento\Customer\Controller\Adminhtml\Index\Edit;
use Magento\Customer\Controller\Adminhtml\Index\Wishlist;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Result\Layout;
use Magento\Store\Model\System\Store;
use Magento\Wishlist\Model\ResourceModel\Item\Collection as WishlistItems;

class CustomerItemRemoval
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly Validator $formKey,
        private readonly Store $websites,
        private readonly ObjectManagerInterface $objects,
        private readonly ManagerInterface $messages,
        private readonly RedirectFactory $redirect
    ) {
    }

    public function aroundExecute(Cart|Wishlist $controller, callable $proceed): mixed
    {
        $request = $controller->getRequest();
        if (!$request instanceof Http || $request->getParam(Activity::REMOVE) === null) {
            return $proceed();
        }

        $cart = $controller instanceof Cart;
        if (!$request->isPost() || $request->getPostValue(Activity::REMOVE) !== '1'
            || !is_string($request->getParam('form_key')) || !$this->formKey->validate($request)
            || !$this->authorization->isAllowed(Edit::ADMIN_RESOURCE)
            || ($cart && !$this->authorization->isAllowed('Magento_Cart::manage'))
        ) {
            throw new AuthorizationException(__('You are not allowed to remove this item.'));
        }

        $customerId = $this->positiveId($request->getParam('id'));
        $itemId = $this->positiveId($request->getPostValue('delete'));
        $params = ['id' => $customerId, Activity::VIEW => $cart ? 'cart' : 'wishlist', '_query' => ItemConfiguration::gridQuery($request)];
        if ($cart) {
            $websiteId = $this->positiveId($request->getParam('website_id'));
            if ($websiteId && array_key_exists($websiteId, $this->websites->getWebsiteOptionHash())) {
                $params['website_id'] = $websiteId;
            }
        }
        if (!$customerId || !$itemId || ($cart && !isset($params['website_id']))
            || (!$cart && ($itemId !== $this->positiveId($request->getParam('delete'))
                // Magento_Wishlist is optional; its collection is built only for a wish-list removal.
                || !$this->objects->create(WishlistItems::class)->addCustomerIdFilter($customerId)
                    ->addFieldToFilter('main_table.wishlist_item_id', $itemId)->getSize()))
        ) {
            $this->messages->addErrorMessage(__('This item is unavailable. Refresh the customer and try again.'));
            return $this->redirect->create()->setPath('customer/index/edit', $params);
        }

        $result = $proceed();
        return $result instanceof Layout ? $this->redirect->create()->setPath('customer/index/edit', $params) : $result;
    }

    private function positiveId(mixed $value): int
    {
        return (is_int($value) || is_string($value)) && preg_match('/\A[1-9][0-9]{0,9}\z/', (string) $value)
            ? (int) $value : 0;
    }
}
