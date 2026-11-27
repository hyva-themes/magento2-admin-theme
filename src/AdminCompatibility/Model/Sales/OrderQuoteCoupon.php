<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Checkout\Helper\Cart;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\InputException;
use Magento\Framework\View\DesignInterface;
use Magento\Quote\Model\Quote;
use Magento\Sales\Block\Adminhtml\Order\Create\Coupons;
use Magento\Sales\Block\Adminhtml\Order\Create\Coupons\Form;
use Magento\Sales\Block\Adminhtml\Order\Create\Items\Grid;
use Magento\SalesRule\Model\Quote\GetCouponCodes;

class OrderQuoteCoupon
{
    private const TEMPLATE = 'Magento_Sales::order/create/coupons/form.phtml';

    public function __construct(
        private readonly OrderQuoteProducts $context,
        private readonly OrderQuotePrice $prices,
        private readonly GetCouponCodes $codes,
        private readonly DesignInterface $design
    ) {
    }

    public function prepare(Quote $quote, Grid $grid): ?array
    {
        $widget = $grid->getChildBlock('coupons');
        $code = (string) $quote->getCouponCode();
        $visible = $widget && $quote->getAllVisibleItems();
        $state = ['visible' => $visible, 'code' => $code, 'maxLength' => Cart::COUPON_CODE_MAX_LENGTH];
        if (!$visible) {
            return $state;
        }

        if (!$this->matches($widget, Coupons::class)) {
            return null;
        }
        $form = $widget->getChildBlock('form');
        $layout = $grid->getLayout();

        return $this->matches($form, Form::class)
            && $layout->getChildNames($widget->getNameInLayout()) === [$form->getNameInLayout()]
            && !$layout->getChildNames($form->getNameInLayout())
            && (int) $widget->getQuote()->getId() === (int) $quote->getId()
            && (string) $widget->getCouponCode() === $code
            && $this->codes->execute($quote) === ($code === '' ? [] : [$code])
            ? $state : null;
    }

    public function prepareMutation(Http $request): ?array
    {
        $raw = $this->context->checkedPost($request);
        if (!$raw || array_diff(array_keys($raw), [OrderQuoteProducts::TOKEN, 'form_key', 'operation', 'coupon_code'])
            || $request->getFiles()->toArray()
            || !is_string($raw['coupon_code'] ?? null)
            || !($quote = $this->context->getQuote())
            || !($grid = $this->prices->grid($this->design->getDesignTheme()))
            || !($state = $this->prepare($quote, $grid))
            || !$state['visible']
        ) {
            return null;
        }

        $operation = $raw['operation'] ?? null;
        if ($operation === 'remove_coupon' && $state['code'] !== '' && $raw['coupon_code'] === $state['code']) {
            $code = '';
        } elseif ($operation === 'apply_coupon' && $state['code'] === '') {
            $code = trim($raw['coupon_code']);
            if ($code === '' || strlen($code) > $state['maxLength']
                || !mb_check_encoding($code, 'UTF-8') || str_contains($raw['coupon_code'], "\0")
            ) {
                throw new InputException(__('Enter a valid coupon code.'));
            }
        } else {
            return null;
        }

        return [
            'form_key' => $raw['form_key'],
            'reset_shipping' => '1',
            'order' => ['coupon' => ['code' => $code, 'append' => $code]],
        ];
    }

    private function matches(mixed $block, string $class): bool
    {
        return $block instanceof $class
            && in_array($block::class, [$class, $class . '\\Interceptor'], true)
            && $block->getTemplate() === self::TEMPLATE;
    }
}
