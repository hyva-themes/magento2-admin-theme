<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Customer\ItemConfiguration;
use Hyva\AdminCompatibility\Model\Sales\OrderProductConfiguration;
use Magento\Backend\Model\Session;
use Magento\Customer\Controller\Adminhtml\Cart\Product\Composite\Cart\Update as UpdateCart;
use Magento\Customer\Controller\Adminhtml\Wishlist\Product\Composite\Wishlist\Update as UpdateWishlist;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\View\DesignInterface;

class CustomerItemConfiguration
{
    public function __construct(
        private readonly ItemConfiguration $items,
        private readonly OrderProductConfiguration $options,
        private readonly Validator $formKey,
        private readonly Session $session,
        private readonly DesignInterface $design,
        private readonly LockManagerInterface $locks,
        private readonly JsonFactory $json
    ) {
    }

    public function aroundExecute(UpdateCart|UpdateWishlist $subject, callable $proceed): mixed
    {
        $request = $subject->getRequest();
        if (!$request instanceof Http || $request->getParam(ItemConfiguration::TOKEN) === null) {
            return $proceed();
        }

        $cart = $subject instanceof UpdateCart;
        $view = $cart ? 'cart' : 'wishlist';
        $original = $request->getPostValue();
        $token = $original[ItemConfiguration::TOKEN] ?? null;
        if (!$request->isPost() || !$this->items->isAllowed($view) || !is_string($original['form_key'] ?? null)
            || !$this->formKey->validate($request) || !is_string($token) || $token !== $request->getParam(ItemConfiguration::TOKEN)
        ) {
            return $this->error(403, (string) __('You are not allowed to update this item.'));
        }

        $id = ItemConfiguration::positiveId($request->getParam('id'));
        $customer = ItemConfiguration::positiveId($cart ? $request->getParam('customer_id') : ($original['customer_id'] ?? null));
        $website = $cart ? ItemConfiguration::positiveId($request->getParam('website_id')) : 0;
        $qty = $original['qty'] ?? null;
        $stale = (string) __('This item changed or is unavailable. Open its configuration again.');
        $routeParams = $cart ? ['id', 'key', 'customer_id', 'website_id'] : ['id', 'key'];
        if (!$id || !$customer || ($cart && !$website) || (array) $request->getQueryValue()
            || array_diff_key($request->getParams(), $original + array_fill_keys($routeParams, true))
        ) {
            return $this->error(409, $stale);
        }
        if (!is_string($qty) || !preg_match('/\A[0-9]{1,8}(?:\.[0-9]{1,4})?\z/', $qty)) {
            return $this->error(422, (string) __('Enter a valid quantity.'));
        }

        $lock = 'hyva_customer_item_' . $view . '_' . $customer;
        if (!$this->locks->lock($lock, 0)) {
            return $this->error(409, $stale);
        }
        try {
            $configuration = $this->items->configuration($view, $customer, $id, $website, $this->design->getDesignTheme());
            if ($configuration === null || !hash_equals($configuration['token'], $token)) {
                return $this->error(409, $stale);
            }
            $groupedWishlist = !empty($configuration['composite']['wishlist']);
            if ($groupedWishlist ? (float) $qty !== (float) $configuration['qty'] : (float) $qty <= 0) {
                return $this->error(422, (string) __('Enter a valid quantity.'));
            }
            $fields = array_diff_key($original, array_fill_keys([ItemConfiguration::TOKEN, 'form_key', 'qty'], true));
            if (!$cart) {
                unset($fields['customer_id']);
            }
            $payload = $this->options->payload($configuration, $fields, $request->getFiles()->toArray());
            $request->setPostValue(['qty' => $qty, 'form_key' => $original['form_key']] + $payload);
            $this->session->unsCompositeProductResult();
            $result = $proceed();
            $update = $this->session->getCompositeProductResult(true);
            if (!$update instanceof DataObject) {
                return $result;
            }
            return $update->getOk() ? $this->json->create()->setData(['message' => ''])
                : $this->error(422, (string) $update->getMessage());
        } catch (InputException $error) {
            return $this->error(422, $error->getMessage());
        } finally {
            $request->setPostValue($original);
            $this->locks->unlock($lock);
        }
    }

    private function error(int $code, string $message): Json
    {
        return $this->json->create()->setHttpResponseCode($code)->setData(['error' => $message]);
    }
}
