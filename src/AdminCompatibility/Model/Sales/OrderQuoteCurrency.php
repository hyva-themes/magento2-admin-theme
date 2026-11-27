<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Magento\Directory\Model\CurrencyFactory;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\InputException;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Quote\Model\Quote;
use Magento\Sales\Block\Adminhtml\Order\Create\Data;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;

class OrderQuoteCurrency
{
    public function __construct(
        private readonly OrderQuoteProducts $context,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly StoreManagerInterface $stores,
        private readonly CurrencyFactory $currencies
    ) {
    }

    public function prepare(Quote $quote, ThemeInterface $theme): ?array
    {
        $current = (string) $quote->getQuoteCurrencyCode();
        $state = ['current' => $current, 'options' => []];
        if (!$quote->getCustomerId()) {
            return $state;
        }

        $store = $quote->getStore();
        $codes = $this->available($store);
        if (count($codes) < 2) {
            return $state;
        }

        $previous = $this->stores->getStore()->getId();
        $this->stores->setCurrentStore($store->getId());
        try {
            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_order_currency']);
            $update->load(['admin-1column', 'default', 'sales_order_create_load_block_data']);
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            $block = $layout->getBlock('data');
            if (!$block instanceof Data || !in_array($block::class, [Data::class, Data::class . '\\Interceptor'], true)
                || $block->getTemplate() !== 'Magento_Sales::order/create/data.phtml'
                || (int) $block->getStoreId() !== (int) $store->getId()
                || (int) $block->getCustomerId() !== (int) $quote->getCustomerId()
            ) {
                return null;
            }
            $options = array_intersect($block->getAvailableCurrencies(), $codes);
            if (!in_array($current, $options, true)) {
                return null;
            }
            foreach ($options as $code) {
                $state['options'][$code] = $block->getCurrencyName($code);
            }
            return $state;
        } finally {
            $this->stores->setCurrentStore($previous);
        }
    }

    public function prepareMutation(Http $request): ?array
    {
        $raw = $this->context->checkedPost($request);
        if (!$raw || array_diff(array_keys($raw), [OrderQuoteProducts::TOKEN, 'form_key', 'operation', 'currency_id'])
            || $request->getFiles()->toArray() || ($raw['operation'] ?? null) !== 'set_currency'
            || !($quote = $this->context->getQuote(false)) || !$quote->getCustomerId()
        ) {
            return null;
        }

        $code = $raw['currency_id'] ?? null;
        if (!is_string($code) || !in_array($code, $this->available($quote->getStore()), true)) {
            throw new InputException(__('Choose a currency with a rate for this store.'));
        }
        return ['form_key' => $raw['form_key'], 'currency_id' => $code];
    }

    private function available(Store $store): array
    {
        $codes = $store->getAvailableCurrencyCodes(true);
        $base = $store->getBaseCurrencyCode();
        $rates = $this->currencies->create()->getCurrencyRates($base, $codes);

        return array_filter($codes, static fn (string $code): bool =>
            $code === $base || (isset($rates[$code]) && (float) $rates[$code] > 0)
        );
    }
}
