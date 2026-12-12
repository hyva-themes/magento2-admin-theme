<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminFoundation\Model\StockClass;
use Magento\Checkout\Helper\Cart;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\InputException;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Quote\Model\Quote;
use Magento\Sales\Block\Adminhtml\Order\Create\Coupons;
use Magento\Sales\Block\Adminhtml\Order\Create\Coupons\Form;
use Magento\Sales\Block\Adminhtml\Order\Create\Items\Grid;
use Magento\SalesRule\Model\Quote\GetCouponCodes;

class OrderQuoteCoupon
{
    private const TEMPLATE = 'Magento_Sales::order/create/coupons/form.phtml';

    /**
     * @param string[] $multipleCouponTemplates Coupon form templates that apply several codes to one quote (Adobe
     *        Commerce Multicoupon). They list the quote's codes, append a new code and remove one code at a time.
     */
    public function __construct(
        private readonly OrderQuoteProducts $context,
        private readonly OrderQuotePrice $prices,
        private readonly ObjectManagerInterface $objects,
        private readonly DesignInterface $design,
        private readonly array $multipleCouponTemplates = []
    ) {
    }

    public function prepare(Quote $quote, Grid $grid): ?array
    {
        $widget = $grid->getChildBlock('coupons');
        $code = (string) $quote->getCouponCode();
        $visible = $widget && $quote->getAllVisibleItems();
        $state = [
            'visible' => $visible, 'code' => $code, 'maxLength' => Cart::COUPON_CODE_MAX_LENGTH,
            'multiple' => false, 'codes' => $code === '' ? [] : [$code],
        ];
        if (!$visible) {
            return $state;
        }

        $template = (string) $widget->getTemplate();
        $multiple = in_array($template, $this->multipleCouponTemplates, true);
        if ((!$multiple && $template !== self::TEMPLATE) || !$this->matches($widget, Coupons::class, $template)) {
            return null;
        }
        $form = $widget->getChildBlock('form');
        $layout = $grid->getLayout();
        if (!$this->matches($form, Form::class, $template)
            || $layout->getChildNames($widget->getNameInLayout()) !== [$form->getNameInLayout()]
            || $layout->getChildNames($form->getNameInLayout())
            || (int) $widget->getQuote()->getId() !== (int) $quote->getId()
            || (string) $widget->getCouponCode() !== $code
        ) {
            return null;
        }
        if (!$multiple) {
            return $this->couponCodes($quote) === $state['codes'] ? $state : null;
        }

        // The codes the Multicoupon form lists: the applied codes, led by the quote's primary code.
        $codes = array_values(array_map('strval', (array) ($quote->getExtensionAttributes()?->getCouponCodes() ?? [])));
        if ($code !== '' && !in_array($code, $codes, true)) {
            array_unshift($codes, $code);
        }

        return ['multiple' => true, 'codes' => $codes] + $state;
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
        if ($state['multiple'] && $operation === 'remove_coupon' && in_array($raw['coupon_code'], $state['codes'], true)) {
            return [
                'form_key' => $raw['form_key'],
                'reset_shipping' => '1',
                'order' => ['coupon' => ['code' => '', 'remove' => $raw['coupon_code']]],
            ];
        }
        if ($operation === 'remove_coupon' && !$state['multiple'] && $state['code'] !== ''
            && $raw['coupon_code'] === $state['code']
        ) {
            $code = '';
        } elseif ($operation === 'apply_coupon' && ($state['code'] === '' || $state['multiple'])) {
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

    /**
     * The quote's codes as Magento\SalesRule\Model\Quote\GetCouponCodes (2.4.7 and later) reports them, so a plugin
     * that adds codes declines the native form. Magento 2.4.6 has no such service: a quote has one coupon code there.
     */
    private function couponCodes(Quote $quote): array
    {
        if (class_exists(GetCouponCodes::class)) {
            return $this->objects->get(GetCouponCodes::class)->execute($quote);
        }
        $code = (string) $quote->getCouponCode();
        return $code === '' ? [] : [$code];
    }

    private function matches(mixed $block, string $class, string $template): bool
    {
        return $block instanceof $class
            && StockClass::is($block, $class)
            && $block->getTemplate() === $template;
    }
}
