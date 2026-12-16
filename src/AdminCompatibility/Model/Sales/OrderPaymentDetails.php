<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminFoundation\Model\StockClass;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\LayoutInterface;
use Magento\Payment\Block\Info;
use Magento\Payment\Block\Info\Instructions;
use Magento\Paypal\Block\Hosted\Pro\Info as HostedPaymentInfo;
use Magento\Paypal\Block\Payment\Info as PaypalPaymentInfo;
use Magento\Paypal\Block\Payment\Info\Billing\Agreement as AgreementPaymentInfo;
use Magento\Paypal\Model\Bml as ExpressCredit;
use Magento\Paypal\Model\Payflow\Bml as PayflowCredit;
use Magento\Sales\Block\Adminhtml\Order\Payment;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment\Transaction;

class OrderPaymentDetails
{
    // PayPal's method codes and Payflow Pro's TRANSPORT_PAYFLOW_TXN_ID, spelled out: PayPal is often removed with a
    // composer replace, and reading its constants would then break every order page, not only PayPal orders.
    private const PAYFLOW_TXN_ID = 'payflow_trxid';
    private const PAYPAL_INFO = [
        'paypal_express' => PaypalPaymentInfo::class,
        'paypal_express_bml' => PaypalPaymentInfo::class,
        'paypal_billing_agreement' => AgreementPaymentInfo::class,
        'payflowpro' => PaypalPaymentInfo::class,
        'payflow_link' => PaypalPaymentInfo::class,
        'payflow_advanced' => PaypalPaymentInfo::class,
        'payflow_express' => PaypalPaymentInfo::class,
        'payflow_express_bml' => PaypalPaymentInfo::class,
        'hosted_pro' => HostedPaymentInfo::class,
    ];
    private const CREDIT_METHODS = [
        'paypal_express_bml' => ExpressCredit::class,
        'payflow_express_bml' => PayflowCredit::class,
    ];

    public function __construct(
        private readonly StockSalesLayout $salesLayout
    ) {
    }

    public function supportsPaypal(Order $order): bool
    {
        $payment = $order->getPayment();
        $method = $payment?->getMethod() ?? '';
        if (!isset(self::PAYPAL_INFO[$method]) || !class_exists(self::PAYPAL_INFO[$method])) {
            return false;
        }
        $credit = self::CREDIT_METHODS[$method] ?? null;

        return $credit === null || StockClass::is($payment->getMethodInstance(), $credit);
    }

    public function supportsPaymentActions(Order $order): bool
    {
        return $this->supportsPaypal($order);
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Payment rendering and action plugins share the gateway predicate.
    public static function usesPayflowGateway(Order $order): bool
    {
        return in_array($order->getPayment()?->getMethod(), [
            'payflowpro', 'payflow_link', 'payflow_advanced',
        ], true);
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Payment and invoice actions use the same transaction reference lookup.
    public static function payflowExpressReference(Transaction $transaction): ?string
    {
        $reference = $transaction->getAdditionalInformation(self::PAYFLOW_TXN_ID);
        return is_string($reference) && $reference !== '' ? $reference : null;
    }

    public function prepare(Order $order, LayoutInterface $layout): ?array
    {
        if ($this->supportsPaypal($order)) {
            return $this->preparePaypal($order, $layout);
        }
        if (!in_array($order->getPayment()?->getMethod(), ['banktransfer', 'cashondelivery'], true)) {
            return [];
        }

        $info = $this->prepareBlock($order, $layout, Instructions::class, 'Magento_Payment::info/instructions.phtml');
        if (!$info instanceof Instructions || !is_string($instructions = $info->getInstructions())) {
            return null;
        }
        return $instructions ? [['label' => (string) __('Payment instructions'), 'value' => $instructions]] : [];
    }

    public function preparePaypal(Order $order, LayoutInterface $layout): ?array
    {
        $expected = self::PAYPAL_INFO[$order->getPayment()?->getMethod() ?? ''] ?? null;
        if ($expected === null) {
            return null;
        }
        $info = $this->prepareBlock($order, $layout, $expected, 'Magento_Payment::info/default.phtml');
        if ($info === null) {
            return null;
        }

        $details = [];
        foreach ($info->getSpecificInformation() as $label => $value) {
            $parts = $info->getValueAsArray($value);
            foreach ($parts as $part) {
                if (!is_scalar($part) && !$part instanceof \Stringable) {
                    return null;
                }
            }
            $details[] = ['label' => (string) $label, 'value' => implode("\n", $parts)];
        }
        return $details;
    }

    private function hasUntranslatedPaymentInfo(LayoutInterface $layout): bool
    {
        foreach ($layout->getChildNames('payment_additional_info') as $name) {
            $block = $layout->getBlock($name);
            if (!$block instanceof AbstractBlock || !$this->salesLayout->isNativeBlock($block)) {
                return true;
            }
        }
        return false;
    }

    private function prepareBlock(Order $order, LayoutInterface $layout, string $expected, string $template): ?Info
    {
        $block = $layout->getBlock('order_payment');
        if (!$block instanceof Payment
            || !StockClass::is($block, Payment::class)
            || (string) $block->getTemplate() !== '' || $layout->getChildNames('order_payment')
            || $layout->getBlock('order_payment_additional') || $layout->getChildNames('order_payment_additional')
            || $layout->getBlock('payment_additional_info') || $this->hasUntranslatedPaymentInfo($layout)
        ) {
            return null;
        }

        $block->setPayment($order->getPayment());
        $info = $block->getChildBlock('info');
        if (!$info instanceof $expected
            || !StockClass::is($info, $expected)
            || $info->getTemplate() !== $template
            || $layout->getChildNames($info->getNameInLayout())
        ) {
            return null;
        }

        return $info;
    }
}
