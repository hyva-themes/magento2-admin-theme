<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\InputException;
use Magento\Framework\View\DesignInterface;
use Magento\Quote\Model\Quote;
use Magento\Sales\Block\Adminhtml\Order\Create\Items\Grid;

/**
 * Adobe Commerce gift card accounts on the order draft: the "Gift Cards" form Magento_GiftCardAccount adds to the
 * quote items grid. Adding and removing a code posts Magento's own giftcard_add and giftcard_remove fields to the
 * signed quote action, where the gift card observer applies them.
 */
class OrderQuoteGiftCards
{
    public const BLOCK = 'giftcardaccount';
    private const MAX_LENGTH = 255;

    public function __construct(
        private readonly OrderQuoteProducts $context,
        private readonly OrderQuotePrice $prices,
        private readonly DesignInterface $design
    ) {
    }

    /**
     * Applied codes, or null when the items grid does not offer gift cards.
     */
    public function prepare(Quote $quote, Grid $grid): ?array
    {
        $block = $this->prices->itemControl($grid, self::BLOCK);
        if (!$block || !$quote->getAllVisibleItems()) {
            return null;
        }

        return [
            'codes' => array_values(array_map('strval', (array) $block->getGiftCards())),
            'maxLength' => self::MAX_LENGTH,
        ];
    }

    public function prepareMutation(Http $request): ?array
    {
        $raw = $this->context->checkedPost($request);
        if (!$raw || array_diff(array_keys($raw), [OrderQuoteProducts::TOKEN, 'form_key', 'operation', 'giftcard_code'])
            || $request->getFiles()->toArray()
            || !is_string($raw['giftcard_code'] ?? null)
            || !($quote = $this->context->getQuote())
            || !($grid = $this->prices->grid($this->design->getDesignTheme()))
            || !($state = $this->prepare($quote, $grid))
        ) {
            return null;
        }

        $operation = $raw['operation'] ?? null;
        if ($operation === 'remove_gift_card' && in_array($raw['giftcard_code'], $state['codes'], true)) {
            return ['form_key' => $raw['form_key'], 'giftcard_remove' => $raw['giftcard_code']];
        }
        if ($operation !== 'apply_gift_card') {
            return null;
        }
        $code = trim($raw['giftcard_code']);
        if ($code === '' || strlen($code) > self::MAX_LENGTH || !mb_check_encoding($code, 'UTF-8') || str_contains($code, "\0")) {
            throw new InputException(__('Enter a valid gift card code.'));
        }

        return ['form_key' => $raw['form_key'], 'giftcard_add' => $code];
    }
}
