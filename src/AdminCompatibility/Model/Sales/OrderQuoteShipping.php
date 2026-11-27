<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\InputException;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address\Rate;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

class OrderQuoteShipping
{
    public function __construct(
        private readonly OrderQuoteProducts $context,
        private readonly ScopeConfigInterface $config,
        private readonly StoreManagerInterface $stores,
        private readonly OrderQuotePickup $pickup
    ) {
    }

    public function getQuote(): ?Quote
    {
        $quote = $this->context->getQuote();
        if (!$quote || $quote->isVirtual() || !$quote->getAllVisibleItems()) {
            return null;
        }

        $shipping = $quote->getShippingAddress();
        if (!$shipping->getId() || !$quote->getBillingAddress()->getId()) {
            return null;
        }

        $previousStore = $this->stores->getStore()->getId();
        $this->stores->setCurrentStore($quote->getStoreId());
        try {
            return $shipping->validate() === true && $quote->getBillingAddress()->validate() === true ? $quote : null;
        } finally {
            $this->stores->setCurrentStore($previousStore);
        }
    }

    public function usesPickup(Rate $rate): bool
    {
        return $rate->getCode() === OrderQuotePickup::METHOD;
    }

    public function pickup(): OrderQuotePickup
    {
        return $this->pickup;
    }

    public function isActiveCarrier(Rate $rate, int $storeId): bool
    {
        return $this->config->isSetFlag('carriers/' . $rate->getCarrier() . '/active', ScopeInterface::SCOPE_STORE, $storeId);
    }

    public function prepareMutation(Http $request): ?array
    {
        $raw = $this->context->checkedPost($request);
        $fields = [OrderQuoteProducts::TOKEN, 'form_key', 'operation', 'shipping_method', OrderQuotePickup::PARAM];
        if (!$raw || array_diff(array_keys($raw), $fields) || !($quote = $this->getQuote())
        ) {
            return null;
        }

        $method = $raw['shipping_method'] ?? null;
        $source = $raw[OrderQuotePickup::PARAM] ?? null;
        $payload = ['form_key' => $raw['form_key']];
        if ($raw['operation'] === 'collect_shipping') {
            return $method === null && $source === null ? $payload + ['collect_shipping_rates' => '1'] : null;
        }
        if ($raw['operation'] !== 'select_shipping' || !is_string($method) || $method === '') {
            return null;
        }

        $address = $quote->getShippingAddress();
        $rate = $address->getShippingRateByCode($method);
        if (!$rate instanceof Rate || $rate->getErrorMessage()
            || !$this->isActiveCarrier($rate, (int) $quote->getStoreId())
        ) {
            return null;
        }

        $payload['order'] = ['shipping_method' => $method];
        if (!$this->usesPickup($rate)) {
            return $source === null ? $payload : null;
        }
        if (!is_string($source) || !isset($this->pickup->locations($quote)[$source])) {
            throw new InputException(__('Select a pickup location available for this store.'));
        }

        return $payload + ['shipping_as_billing' => '0'];
    }

    public function rememberSelection(string $method, ?string $source): void
    {
        $quote = $this->context->getQuote(false);
        if ($quote && $quote->getShippingAddress()->getShippingMethod() === $method) {
            $this->pickup->remember($quote, $source);
        }
    }
}
