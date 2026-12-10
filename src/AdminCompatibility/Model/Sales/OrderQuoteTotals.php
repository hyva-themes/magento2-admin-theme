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
use Magento\Framework\View\LayoutInterface;
use Magento\Quote\Model\Quote;

class OrderQuoteTotals
{
    /**
     * @param array<string, string> $valueRenderers Totals other modules render as several rows, by total code: the
     *        order create totals renderer whose getValues() returns the rows, label => amount (Adobe Commerce gift
     *        wrapping prints its order, item and printed card amounts this way).
     */
    public function __construct(
        private readonly PriceCurrencyInterface $currency,
        private readonly LayoutInterface $layout,
        private readonly array $valueRenderers = []
    ) {
    }

    public function prepare(Quote $quote): ?array
    {
        $address = $quote->isVirtual() ? $quote->getBillingAddress() : $quote->getShippingAddress();
        $totals = $footer = [];
        foreach ($address->getTotals() as $total) {
            $title = $total->getTitle();
            if ($title !== null && !is_scalar($title) && !$title instanceof Phrase) {
                return null;
            }
            $code = (string) $total->getCode();
            $renderer = $this->valueRenderers[$code] ?? null;
            if ($renderer !== null) {
                $block = $this->layout->createBlock($renderer);
                if (!$block instanceof $renderer || !in_array($block::class, [$renderer, $renderer . '\\Interceptor'], true)) {
                    return null;
                }
                foreach ($block->setTotal($total)->getValues() as $label => $value) {
                    if (!is_numeric($value)) {
                        return null;
                    }
                    $totals[] = ['key' => $code . ':' . $label, 'label' => (string) __($label), 'value' => $this->format($quote, (float) $value)];
                }
                continue;
            }
            if ((string) $title === '' || !is_numeric($total->getValue())) {
                continue;
            }
            $row = ['key' => $code, 'label' => (string) $title, 'value' => $this->format($quote, (float) $total->getValue())];
            // Magento's totals block prints the footer area (the grand total) after every other row.
            if ($total->getArea() === 'footer') {
                $footer[] = $row;
            } else {
                $totals[] = $row;
            }
        }
        return [...$totals, ...$footer];
    }

    private function format(Quote $quote, float $value): string
    {
        return $this->currency->format(
            $value,
            false,
            PriceCurrencyInterface::DEFAULT_PRECISION,
            $quote->getStore(),
            $quote->getQuoteCurrencyCode()
        );
    }
}
