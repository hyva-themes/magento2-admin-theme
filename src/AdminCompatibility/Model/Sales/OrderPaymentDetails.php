<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\LayoutInterface;
use Magento\Payment\Block\Info;
use Magento\Payment\Block\Info\Instructions;
use Magento\Paypal\Block\Hosted\Pro\Info as HostedPaymentInfo;
use Magento\Paypal\Block\Payment\Info as PaypalPaymentInfo;
use Magento\Paypal\Block\Payment\Info\Billing\Agreement as AgreementPaymentInfo;
use Magento\Paypal\Model\Bml as ExpressCredit;
use Magento\Paypal\Model\Config as PaypalConfig;
use Magento\Paypal\Model\Payflow\Bml as PayflowCredit;
use Magento\Paypal\Model\Payflow\Pro as PayflowPro;
use Magento\Sales\Block\Adminhtml\Order\Payment;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment\Transaction;

class OrderPaymentDetails
{
    private const PAYPAL_INFO = [
        PaypalConfig::METHOD_WPP_EXPRESS => PaypalPaymentInfo::class,
        PaypalConfig::METHOD_WPP_BML => PaypalPaymentInfo::class,
        PaypalConfig::METHOD_BILLING_AGREEMENT => AgreementPaymentInfo::class,
        PaypalConfig::METHOD_PAYFLOWPRO => PaypalPaymentInfo::class,
        PaypalConfig::METHOD_PAYFLOWLINK => PaypalPaymentInfo::class,
        PaypalConfig::METHOD_PAYFLOWADVANCED => PaypalPaymentInfo::class,
        PaypalConfig::METHOD_WPP_PE_EXPRESS => PaypalPaymentInfo::class,
        PaypalConfig::METHOD_WPP_PE_BML => PaypalPaymentInfo::class,
        PaypalConfig::METHOD_HOSTEDPRO => HostedPaymentInfo::class,
    ];
    private const CREDIT_METHODS = [
        PaypalConfig::METHOD_WPP_BML => ExpressCredit::class,
        PaypalConfig::METHOD_WPP_PE_BML => PayflowCredit::class,
    ];

    public function __construct(
        private readonly StockSalesLayout $salesLayout
    ) {
    }

    public function supportsPaypal(Order $order): bool
    {
        $payment = $order->getPayment();
        $method = $payment?->getMethod() ?? '';
        if (!isset(self::PAYPAL_INFO[$method])) {
            return false;
        }
        $credit = self::CREDIT_METHODS[$method] ?? null;

        return $credit === null || in_array($payment->getMethodInstance()::class, [$credit, $credit . '\\Interceptor'], true);
    }

    public function supportsPaymentActions(Order $order): bool
    {
        return $this->supportsPaypal($order);
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Payment rendering and action plugins share the gateway predicate.
    public static function usesPayflowGateway(Order $order): bool
    {
        return in_array($order->getPayment()?->getMethod(), [
            PaypalConfig::METHOD_PAYFLOWPRO, PaypalConfig::METHOD_PAYFLOWLINK, PaypalConfig::METHOD_PAYFLOWADVANCED,
        ], true);
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Payment and invoice actions use the same transaction reference lookup.
    public static function payflowExpressReference(Transaction $transaction): ?string
    {
        $reference = $transaction->getAdditionalInformation(PayflowPro::TRANSPORT_PAYFLOW_TXN_ID);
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
            || !in_array($block::class, [Payment::class, Payment::class . '\\Interceptor'], true)
            || (string) $block->getTemplate() !== '' || $layout->getChildNames('order_payment')
            || $layout->getBlock('order_payment_additional') || $layout->getChildNames('order_payment_additional')
            || $layout->getBlock('payment_additional_info') || $this->hasUntranslatedPaymentInfo($layout)
        ) {
            return null;
        }

        $block->setPayment($order->getPayment());
        $info = $block->getChildBlock('info');
        if (!$info instanceof $expected
            || !in_array($info::class, [$expected, $expected . '\\Interceptor'], true)
            || $info->getTemplate() !== $template
            || $layout->getChildNames($info->getNameInLayout())
        ) {
            return null;
        }

        return $info;
    }
}
