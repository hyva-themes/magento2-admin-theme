<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;
use Magento\Sales\Model\AdminOrder\Create;

class OrderQuoteConfigurationResult
{
    private ?Quote $quote = null;
    private int $itemId = 0;
    private ?Item $item = null;
    private array $removed = [];
    private bool $saved = false;

    public function capture(Quote $quote, int $id, callable $proceed): array
    {
        $this->quote = $quote;
        $this->itemId = $id;
        try {
            $result = $proceed();
            return [$result, $this->saved ? $this->item : null, $this->removed];
        } finally {
            $this->quote = $this->item = null;
            $this->itemId = 0;
            $this->removed = [];
            $this->saved = false;
        }
    }

    public function aroundUpdateItem(Quote $quote, callable $proceed, $itemId, $buyRequest, $params = null): mixed
    {
        if ($quote !== $this->quote || (int) $itemId !== $this->itemId) {
            return $proceed($itemId, $buyRequest, $params);
        }

        $before = $quote->getAllVisibleItems();
        $item = $proceed($itemId, $buyRequest, $params);
        $this->item = $item instanceof Item ? $item : null;
        foreach ($before as $previous) {
            if ($previous->isDeleted()) {
                $this->removed[(int) $previous->getId()] = true;
            }
        }
        return $item;
    }

    public function afterSaveQuote(Create $order, mixed $result): mixed
    {
        if ($this->item && $this->quote === $order->getQuote()) {
            $this->saved = true;
        }
        return $result;
    }
}
