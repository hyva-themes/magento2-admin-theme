<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Framework\Phrase;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Quote\Model\Quote;

class OrderQuoteTotals
{
    public function __construct(private readonly PriceCurrencyInterface $currency)
    {
    }

    public function prepare(Quote $quote): ?array
    {
        $address = $quote->isVirtual() ? $quote->getBillingAddress() : $quote->getShippingAddress();
        $totals = [];
        foreach ($address->getTotals() as $total) {
            $title = $total->getTitle();
            if ($title !== null && !is_scalar($title) && !$title instanceof Phrase) {
                return null;
            }
            if ((string) $title === '' || !is_numeric($total->getValue())) {
                continue;
            }
            $totals[] = [
                'key' => (string) $total->getCode(),
                'label' => (string) $title,
                'value' => $this->currency->format(
                    (float) $total->getValue(),
                    false,
                    PriceCurrencyInterface::DEFAULT_PRECISION,
                    $quote->getStore(),
                    $quote->getQuoteCurrencyCode()
                ),
            ];
        }
        return $totals;
    }
}
