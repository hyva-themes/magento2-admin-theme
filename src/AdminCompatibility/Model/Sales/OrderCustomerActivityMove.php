<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Backend\Model\Session\Quote as QuoteSession;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\DesignInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;
use Magento\Sales\Block\Adminhtml\Order\Create\Items\Grid;
use Magento\Wishlist\Model\Wishlist;

class OrderCustomerActivityMove
{
    private array $cartAvailability = [];
    private array $wishlists = [];

    public function __construct(
        private readonly OrderQuoteProducts $context,
        private readonly OrderQuotePrice $prices,
        private readonly AuthorizationInterface $authorization,
        private readonly QuoteSession $session,
        private readonly CartRepositoryInterface $carts,
        private readonly DesignInterface $design
    ) {
    }

    public function destinations(Quote $quote, Item $item, Grid $grid): array
    {
        $customer = (int) $quote->getCustomerId();
        if (!$customer || !$this->authorization->isAllowed('Magento_Customer::customer')
            || $customer !== (int) $grid->getCustomerId() || !$grid->getMoveToCustomerStorage()
            || !$this->ownsItem($quote, $item)
        ) {
            return [];
        }

        // Stock restore uses the first pending source match, regardless of which draft line is moved.
        $pending = (array) $this->session->getTransferredItems();
        $cart = empty($pending['cart']) && ($this->cartAvailability[(int) $quote->getId()] ??= $this->canUseCart($quote))
            ? ['cart' => (string) __('Shopping Cart')] : [];
        $wishlist = empty($pending['wishlist']) && $grid->isMoveToWishlistAllowed($item)
            ? $this->wishlistDestinations($quote, $grid) : [];

        return $cart + $wishlist;
    }

    public function prepareMutation(Http $request): ?array
    {
        $raw = $this->context->checkedPost($request);
        if (!$raw || array_diff(array_keys($raw), [OrderQuoteProducts::TOKEN, 'form_key', 'operation', 'activity_group', 'item_id'])
            || ($raw['operation'] ?? null) !== 'customer_activity_move' || $request->getFiles()->toArray()
            || !$this->authorization->isAllowed('Magento_Customer::customer')
        ) {
            return null;
        }

        $id = $raw['item_id'] ?? null;
        $destination = $raw['activity_group'] ?? null;
        if (!is_string($id) || !preg_match('/\A[1-9][0-9]{0,9}\z/', $id) || !is_string($destination)
            || !($quote = $this->context->getQuote()) || !($item = $quote->getItemById((int) $id)) instanceof Item
            || !($grid = $this->prices->grid($this->design->getDesignTheme()))
            || !isset($this->destinations($quote, $item, $grid)[$destination])
        ) {
            return null;
        }

        $qty = (float) $item->getQty();
        $fields = ['qty' => $qty, 'action' => $destination];
        if (!$item->getNoDiscount()) {
            $fields['use_discount'] = '1';
        }
        if (in_array((int) $id, array_map('intval', (array) $this->session->getAllowQuoteItemsGiftMessage()), true)) {
            $fields['giftmessage'] = '1';
        }
        if ($item->hasCustomPrice()) {
            $original = $item->getOriginalCustomPrice() ?? $item->getCustomPrice();
            if (!$this->prices->valid(number_format((float) $original, 4, '.', ''), $qty)) {
                throw new InputException(__('The quantity and current custom price are too large to save.'));
            }
            $fields['custom_price'] = (float) $original;
        }

        return [
            'form_key' => $raw['form_key'],
            'reset_shipping' => '1',
            'update_items' => '1',
            'item' => [(int) $id => $fields],
        ];
    }

    private function ownsItem(Quote $quote, Item $item): bool
    {
        return $item->getId() && $quote->getItemById((int) $item->getId()) === $item
            && !$item->isDeleted() && !$item->getParentItemId() && !$item->getParentItem()
            && !$item->getOptionByCode('additional_options') && (float) $item->getQty() > 0;
    }

    private function wishlistDestinations(Quote $quote, Grid $grid): array
    {
        $id = (int) $quote->getId();
        if (isset($this->wishlists[$id])) {
            return $this->wishlists[$id];
        }
        $choices = [];
        foreach ($grid->getCustomerWishlists() as $wishlist) {
            if (!$wishlist instanceof Wishlist || !$wishlist->getId()
                || (int) $wishlist->getCustomerId() !== (int) $quote->getCustomerId()
            ) {
                return $this->wishlists[$id] = [];
            }
            $choices['wishlist_' . (int) $wishlist->getId()] = (string) $wishlist->getName();
        }
        return $this->wishlists[$id] = count($choices) <= 1 ? ['wishlist' => (string) __('Wish List')] : $choices;
    }

    private function canUseCart(Quote $quote): bool
    {
        $customer = (int) $quote->getCustomerId();
        $store = (int) $quote->getStoreId();
        try {
            $cart = $this->carts->getForCustomer($customer, [$store]);
        } catch (NoSuchEntityException) {
            return true;
        }
        return $cart instanceof Quote && $cart->getId() && (int) $cart->getId() !== (int) $quote->getId()
            && $cart->getIsActive() && (int) $cart->getCustomerId() === $customer && (int) $cart->getStoreId() === $store;
    }
}
