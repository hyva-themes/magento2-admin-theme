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
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\InputException;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class OrderReviewPage
{
    public const HANDLE = 'hyva_admin_order_review';
    public const TOKEN = 'hyva_admin_order_review';

    public function __construct(
        private readonly OrderQuoteProducts $context,
        private readonly OrderQuotePayment $payment,
        private readonly OrderQuoteTotals $totals,
        private readonly OrderReviewControls $controls,
        private readonly OrderProductConfiguration $configuration,
        private readonly StoreManagerInterface $stores,
        private readonly AuthorizationInterface $authorization,
        private readonly EncryptorInterface $encryptor,
        private readonly DesignInterface $design,
        private readonly LoggerInterface $logger,
        private readonly OrderQuotePickup $pickup,
        private readonly OrderReviewDraft $draft,
        private readonly OrderQuotePrice $prices
    ) {
    }

    public function prepare(ThemeInterface $theme): ?array
    {
        $previousStore = $this->stores->getStore()->getId();
        try {
            $quote = $this->payment->getQuote();
            if (!$quote || (!$quote->getCustomerId() && !$quote->getCustomerIsGuest()
                && !$this->authorization->isAllowed('Magento_Customer::manage'))
            ) {
                return null;
            }
            $this->stores->setCurrentStore($quote->getStoreId());
            $quote->collectTotals();
            $payment = $this->payment->methods($quote, $theme);
            $totals = $this->totals->prepare($quote);
            $controls = $this->controls->prepare($quote, $theme);
            if ($payment === null || $totals === null || $controls === null) {
                return null;
            }

            foreach ($this->draft->account() as $name => $value) {
                $field = $controls['account'][$name] ?? null;
                $value = $field ? $this->controls->accountValue($field, $value) : null;
                if ($field && $this->controls->acceptsAccountValue($field, $value)) {
                    $controls['account'][$name]['value'] = $value;
                }
            }

            $selected = $payment['selected'];
            $items = $this->items($quote, $theme);
            if ($items === null) {
                return null;
            }
            $pickup = $this->pickup->selected($quote);
            $shipping = $quote->isVirtual() ? null : $quote->getShippingAddress();
            if ($shipping?->getShippingMethod() === OrderQuotePickup::METHOD && !$pickup) {
                return null;
            }
            $destination = $pickup ? $this->pickup->address($quote, $pickup) : $shipping;
            $review = $controls + [
                'quote' => (int) $quote->getId(), 'items' => $items, 'totals' => $totals,
                'couponCode' => (string) $quote->getCouponCode(),
                'billing' => $this->address($quote->getBillingAddress()),
                'shipping' => $destination ? $this->address($destination) : [],
                'shippingMethod' => (string) $shipping?->getShippingDescription(),
                'shippingCode' => (string) $shipping?->getShippingMethod(),
                'pickup' => $pickup ? ['code' => $pickup->getSourceCode(), 'name' => $pickup->getName()] : null,
                'payment' => $selected, 'paymentLabel' => $payment['methods'][$selected]['label'] ?? '',
                'paymentDetail' => $payment['detail'], 'submissionPayment' => $payment['submission'],
                'currency' => (string) $quote->getQuoteCurrencyCode(),
                'warning' => implode(' ', array_map(static fn ($message): string => (string) $message->getText(), $quote->getErrors())),
            ];
            $ready = $payment['submission']
                && !array_filter($items, static fn (array $item): bool => $item['hasError'])
                && !$quote->getHasError()
                && !array_filter($controls['account'], fn (array $field): bool => $field['required']
                    && !$this->controls->acceptsAccountValue($field, $field['value']));
            $reviewToken = $this->encryptor->hash($this->context->token() . ':' . json_encode($review, JSON_THROW_ON_ERROR));

            return $this->context->requestContext($quote) + $this->draft->restore($review) + [
                'stage' => 'review', 'ready' => $ready,
                'reviewToken' => $reviewToken,
                'save' => $this->context->url('save'),
                'back' => $this->context->url('index', [OrderAddressesPage::PARAM => 'payment']),
                'products' => $this->context->url(),
                'addresses' => $this->context->url('index', [OrderAddressesPage::PARAM => 'addresses']),
            ];
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate Magento order review.', ['exception' => $error]);
            return null;
        } finally {
            $this->stores->setCurrentStore($previousStore);
        }
    }

    public function prepareMutation(Http $request): ?array
    {
        $raw = $this->context->checkedPost($request);
        if (!$raw || ($raw['operation'] ?? null) !== 'order_account'
            || array_diff(array_keys($raw), [OrderQuoteProducts::TOKEN, 'form_key', 'operation', 'account'])
            || !is_array($raw['account'] ?? null)
        ) {
            return null;
        }
        $review = $this->prepare($this->design->getDesignTheme());
        $account = $review['account'] ?? null;
        if (!$account || array_diff_key($raw['account'], $account) || array_diff_key($account, $raw['account'])) {
            return null;
        }

        $posted = $raw['account'];
        foreach ($account as $name => $field) {
            if ($field['type'] === 'multiselect' && $posted[$name] === '') {
                $posted[$name] = [];
            }
            if (!$this->controls->acceptsAccountValue($field, $posted[$name])) {
                throw new InputException(match ($name) {
                    'email' => __('Enter a valid email address for this order.'),
                    'group_id' => __('Select an available customer group.'),
                    default => __('Check the value of %1.', $field['label']),
                });
            }
        }

        return ['form_key' => $raw['form_key'], 'order' => ['account' => $this->accountPayload($account, $posted)]];
    }

    public function accountPayload(array $fields, ?array $values = null): array
    {
        return $this->controls->accountPayload($fields, $values ?? array_map(static fn (array $field) => $field['value'], $fields));
    }

    public function rememberAccount(array $values): void
    {
        unset($values['email'], $values['group_id']);
        $quote = $values ? $this->context->getQuote(false) : null;
        if (!$quote) {
            return;
        }
        foreach (array_keys($values) as $name) {
            $values[$name] = $quote->getData('customer_' . $name) ?? $quote->getCustomer()->getCustomAttribute($name)?->getValue();
        }
        $this->draft->rememberAccount($values);
    }

    private function items(Quote $quote, ThemeInterface $theme): ?array
    {
        $items = [];
        $visible = $quote->getAllVisibleItems();
        if (!$visible) {
            return $items;
        }
        $priceGrid = $this->prices->grid($theme);
        if (!$priceGrid) {
            return null;
        }
        foreach ($visible as $item) {
            $prices = $this->prices->prices($priceGrid, $item);
            if ($prices === null) {
                return null;
            }
            $items[] = $prices + [
                'id' => (int) $item->getId(), 'name' => (string) $item->getName(), 'sku' => (string) $item->getSku(),
                'qty' => (float) $item->getQty(), 'discount' => (float) $item->getTotalDiscountAmount(),
                'usesDiscount' => !$item->getNoDiscount(),
                'options' => $this->configuration->summarize($item),
                'tax' => (float) $item->getTaxAmount(), 'hasError' => (bool) $item->getHasError(),
                'error' => $item->getHasError() ? implode(' ', array_map('strval', $item->getMessage(false))) : '',
            ];
        }
        return $items;
    }

    private function address(Address $address): array
    {
        return array_filter(array_map('strval', [
            'id' => $address->getId(), 'contact' => $address->getName(), 'company' => $address->getCompany(),
            'street' => implode(', ', $address->getStreet()), 'city' => $address->getCity(), 'region' => $address->getRegion(),
            'region_id' => $address->getRegionId(), 'postcode' => $address->getPostcode(), 'country' => $address->getCountryId(),
            'telephone' => $address->getTelephone(), 'vat' => $address->getVatId(), 'fax' => $address->getFax(),
        ]), static fn (string $value): bool => $value !== '');
    }
}
