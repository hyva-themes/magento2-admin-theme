<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Sales\OrderCustomerActivityAction;
use Hyva\AdminCompatibility\Model\Sales\OrderCustomerActivityConfigurationAction;
use Hyva\AdminCompatibility\Model\Sales\OrderCustomerActivityMove;
use Hyva\AdminCompatibility\Model\Sales\OrderCustomerActivityReturn;
use Hyva\AdminCompatibility\Model\Sales\OrderDraftVat;
use Hyva\AdminCompatibility\Model\Sales\OrderProductBatch;
use Hyva\AdminCompatibility\Model\Sales\OrderQuoteAddresses;
use Hyva\AdminCompatibility\Model\Sales\OrderQuoteCoupon;
use Hyva\AdminCompatibility\Model\Sales\OrderQuoteGiftCards;
use Hyva\AdminCompatibility\Model\Sales\OrderQuoteGiftWrapping;
use Hyva\AdminCompatibility\Model\Sales\OrderQuoteCurrency;
use Hyva\AdminCompatibility\Model\Sales\OrderQuotePayment;
use Hyva\AdminCompatibility\Model\Sales\OrderQuotePickup;
use Hyva\AdminCompatibility\Model\Sales\OrderQuoteProducts;
use Hyva\AdminCompatibility\Model\Sales\OrderQuoteShipping;
use Hyva\AdminCompatibility\Model\Sales\OrderQuoteSku;
use Hyva\AdminCompatibility\Model\Sales\OrderReviewPage;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\InputException;
use Magento\Quote\Model\Quote\Item;
use Magento\Sales\Controller\Adminhtml\Order\Create\LoadBlock;
use Psr\Log\LoggerInterface;

class OrderQuoteAction
{
    public function __construct(
        private readonly Http $request,
        private readonly OrderQuoteProducts $products,
        private readonly OrderCustomerActivityAction $activity,
        private readonly OrderCustomerActivityConfigurationAction $configureActivity,
        private readonly OrderCustomerActivityMove $move,
        private readonly OrderCustomerActivityReturn $returns,
        private readonly OrderWishlistMoveGuard $wishlistMoves,
        private readonly OrderConfiguredWishlistTransfer $wishlistTransfers,
        private readonly OrderQuoteAddresses $addresses,
        private readonly OrderDraftVat $vat,
        private readonly OrderQuoteCoupon $coupon,
        private readonly OrderQuoteCurrency $currency,
        private readonly OrderQuoteShipping $shipping,
        private readonly OrderQuotePayment $payment,
        private readonly OrderReviewPage $review,
        private readonly JsonFactory $json,
        private readonly LoggerInterface $logger,
        private readonly OrderProductBatch $batch,
        private readonly OrderQuoteGiftCards $giftCards,
        private readonly OrderQuoteSku $sku,
        private readonly OrderQuoteGiftWrapping $giftWrapping
    ) {
    }

    public function aroundExecute(LoadBlock $action, callable $proceed): mixed
    {
        if ($this->request->getPostValue(OrderQuoteProducts::TOKEN) === null) {
            return $proceed();
        }

        $operation = $this->request->getPostValue('operation');
        if ($operation === OrderProductBatch::OPERATION) {
            return $this->batch->execute($this->request, $proceed);
        }

        $wishlistItem = $wishlistSource = $return = null;
        try {
            $adapter = match ($operation) {
                'addresses' => $this->addresses,
                OrderDraftVat::UPDATE_GROUP => $this->vat,
                'apply_coupon', 'remove_coupon' => $this->coupon,
                'apply_gift_card', 'remove_gift_card' => $this->giftCards,
                OrderQuoteSku::OPERATION => $this->sku,
                'customer_activity_add', 'customer_activity_remove', 'customer_activity_clear' => $this->activity,
                OrderCustomerActivityConfigurationAction::OPERATION => $this->configureActivity,
                'customer_activity_move' => $this->move,
                OrderCustomerActivityReturn::OPERATION => $this->returns,
                'set_currency' => $this->currency,
                'collect_shipping', 'select_shipping' => $this->shipping,
                'select_payment', OrderQuotePayment::USE_BALANCE => $this->payment,
                'order_account' => $this->review,
                OrderQuoteGiftWrapping::OPERATION => $this->giftWrapping,
                default => $this->products,
            };
            $payload = $adapter->prepareMutation($this->request);
            if ($adapter === $this->configureActivity) {
                $wishlistSource = $payload['wishlist'] ?? null;
                $payload = $payload['post'] ?? null;
            }
            if ($adapter === $this->returns) {
                $return = $payload;
                $payload = $return['post'] ?? null;
            }
            if ($payload && $adapter === $this->move) {
                $id = array_key_first($payload['item']);
                if (str_starts_with($payload['item'][$id]['action'], 'wishlist')) {
                    $wishlistItem = $this->products->getQuote(false)?->getItemById($id);
                    if (!$wishlistItem instanceof Item) {
                        $payload = null;
                    }
                }
            }
        } catch (InputException $error) {
            return $this->json->create()->setHttpResponseCode(422)->setData(['error' => $error->getMessage()]);
        } catch (\Exception $error) {
            $this->logger->warning('Cannot verify native order quote action.', ['exception' => $error]);
            $payload = null;
        }
        if ($payload === null) {
            return $this->json->create()->setHttpResponseCode(409)->setData([
                'error' => (string) __('Reload the order to check the current draft before trying again.'),
            ]);
        }

        $original = $this->request->getPostValue();
        $this->request->setPostValue($payload);
        try {
            if ($wishlistSource) {
                return $this->wishlistTransfers->protect($wishlistSource, $proceed);
            }
            if ($return) {
                return $this->returns->completeReturn($return, $proceed);
            }
            if ($operation === 'customer_activity_add') {
                return $this->returns->trackAdd($payload, $proceed);
            }
            if ($operation === 'configure_update') {
                return $this->returns->trackConfiguration($payload, $proceed);
            }
            if ($operation === 'select_shipping') {
                $result = $proceed();
                $this->shipping->rememberSelection($original['shipping_method'], $original[OrderQuotePickup::PARAM] ?? null);
                return $result;
            }
            if ($adapter === $this->review) {
                $result = $proceed();
                $this->review->rememberAccount($payload['order']['account']);
                return $result;
            }
            return $wishlistItem ? $this->wishlistMoves->protect($wishlistItem, $proceed) : $proceed();
        } catch (InputException $error) {
            return $this->json->create()->setHttpResponseCode(422)->setData(['error' => $error->getMessage()]);
        } finally {
            $this->request->setPostValue($original);
        }
    }
}
