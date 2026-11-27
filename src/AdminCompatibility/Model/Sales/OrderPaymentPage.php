<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Framework\View\Design\ThemeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class OrderPaymentPage
{
    public const HANDLE = 'hyva_admin_order_payment';

    public function __construct(
        private readonly OrderQuoteProducts $context,
        private readonly OrderQuotePayment $payment,
        private readonly OrderQuoteTotals $totals,
        private readonly StoreManagerInterface $stores,
        private readonly LoggerInterface $logger
    ) {
    }

    public function prepare(ThemeInterface $theme): ?array
    {
        $previousStore = $this->stores->getStore()->getId();
        try {
            $quote = $this->payment->getQuote();
            if (!$quote) {
                return null;
            }
            $this->stores->setCurrentStore($quote->getStoreId());
            $quote->collectTotals();
            $payment = $this->payment->methods($quote, $theme);
            $totals = $this->totals->prepare($quote);
            if ($payment === null || $totals === null) {
                return null;
            }
            return $this->context->requestContext($quote) + $payment + [
                'stage' => 'payment', 'totals' => $totals, 'virtual' => $quote->isVirtual(),
                'review' => $this->context->url('index', [OrderAddressesPage::PARAM => 'review']),
                'back' => $this->context->url('index', [
                    OrderAddressesPage::PARAM => $quote->isVirtual() ? 'addresses' : 'shipping',
                ]),
            ];
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate Magento order draft payment.', ['exception' => $error]);
            return null;
        } finally {
            $this->stores->setCurrentStore($previousStore);
        }
    }
}
