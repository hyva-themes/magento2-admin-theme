<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\DesignInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;

class OrderCustomerActivityAction
{
    private const ADD = [
        'cart' => 'add_cart_item',
        'wishlist' => 'add_wishlist_item',
        'reorder' => 'add_order_item',
        'compared' => 'add',
        'pcompared' => 'add',
        'pviewed' => 'add',
    ];
    private const REMOVE = ['cart', 'wishlist', 'compared'];

    public function __construct(
        private readonly OrderQuoteProducts $context,
        private readonly OrderCustomerActivity $activity,
        private readonly AuthorizationInterface $authorization,
        private readonly CartRepositoryInterface $carts,
        private readonly DesignInterface $design
    ) {
    }

    public function prepareMutation(Http $request): ?array
    {
        $raw = $this->context->checkedPost($request);
        if (!$raw || array_diff(array_keys($raw), [OrderQuoteProducts::TOKEN, 'form_key', 'operation', 'activity_group', 'item_id', 'qty'])
            || $request->getFiles()->toArray()
            || !$this->authorization->isAllowed('Magento_Customer::customer')
            || !($quote = $this->context->getQuote()) || !$quote->getCustomerId()
        ) {
            return null;
        }

        $group = $raw['activity_group'] ?? null;
        $op = $raw['operation'] ?? null;
        if (!is_string($group) || !isset(self::ADD[$group])) {
            return null;
        }
        $theme = $this->design->getDesignTheme();
        $payload = ['form_key' => $raw['form_key'], 'reset_shipping' => '1'];
        if ($op === 'customer_activity_clear') {
            return $group === 'cart' && !array_key_exists('item_id', $raw) && !array_key_exists('qty', $raw)
                && $this->hasCustomerCart($quote) && $this->activity->canClearCart($quote, $theme)
                ? $payload + ['sidebar' => ['empty_customer_cart' => '1']]
                : null;
        }

        $remove = $op === 'customer_activity_remove';
        $id = $raw['item_id'] ?? null;
        $cartAdd = !$remove && $group === 'cart';
        if (!is_string($id) || !preg_match('/\A[1-9][0-9]{0,9}\z/', $id)
            || ($remove ? !in_array($group, self::REMOVE, true) : $op !== 'customer_activity_add')
            || array_key_exists('qty', $raw) !== $cartAdd
            || !($row = $this->activity->resolve($quote, $theme, $group, (int) $id, $remove))
        ) {
            return null;
        }
        if ($remove) {
            return (int) ($row['removeId'] ?? 0) === (int) $id
                ? $payload + ['sidebar' => ['remove' => [(int) $id => $group]]]
                : null;
        }
        if (!$row['canAdd'] || (int) $row['id'] !== (int) $id) {
            return null;
        }

        $qty = $row['qty'] ?? 1;
        if ($cartAdd) {
            $requested = $raw['qty'];
            // Magento removes the transferred source line after placing the order.
            if (!is_string($requested) || !preg_match('/\A[0-9]{1,8}(?:\.[0-9]{1,4})?\z/', $requested)
                || (float) $requested <= 0 || (float) $requested !== (float) $qty
            ) {
                throw new InputException(__('The cart quantity changed. Reload Customer Activity and try again.'));
            }
            $qty = $requested;
        }

        return $payload + ['sidebar' => [self::ADD[$group] => [(int) $id => $qty]]];
    }

    private function hasCustomerCart(Quote $quote): bool
    {
        $customer = (int) $quote->getCustomerId();
        $store = (int) $quote->getStoreId();
        try {
            $cart = $this->carts->getForCustomer($customer, [$store]);
        } catch (NoSuchEntityException) {
            return false;
        }

        return $cart instanceof Quote && $cart->getId() && (int) $cart->getId() !== (int) $quote->getId()
            && $cart->getIsActive() && (int) $cart->getCustomerId() === $customer
            && (int) $cart->getStoreId() === $store && $cart->getAllItems();
    }
}
