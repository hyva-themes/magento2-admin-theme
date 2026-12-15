<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\Grid\LegacyLayout;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\InputException;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\LayoutInterface;
use Magento\OfflinePayments\Block\Form as OfflineForms;
use Magento\OfflinePayments\Model as OfflineMethods;
use Magento\Payment\Block\Form as PaymentForm;
use Magento\Payment\Model\Method\Free;
use Magento\Paypal\Block\Payment\Form\Billing\Agreement as AgreementForm;
use Magento\Paypal\Model\Method\Agreement;
use Magento\Paypal\Model\Payment\Method\Billing\AbstractAgreement;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address\Rate;
use Magento\Sales\Block\Adminhtml\Order\Create\Billing\Method;
use Magento\Sales\Block\Adminhtml\Order\Create\Billing\Method\Form;
use Magento\Store\Model\StoreManagerInterface;

class OrderQuotePayment
{
    public const USE_BALANCE = 'use_balance';
    private const FORM = 'order.create.billing.method.form';
    private const BILLING_AGREEMENT = 'paypal_billing_agreement';
    private const METHODS = [
        'banktransfer' => [OfflineMethods\Banktransfer::class, OfflineForms\Banktransfer::class, 'Magento_OfflinePayments::form/banktransfer.phtml'],
        'cashondelivery' => [OfflineMethods\Cashondelivery::class, OfflineForms\Cashondelivery::class, 'Magento_OfflinePayments::form/cashondelivery.phtml'],
        'checkmo' => [OfflineMethods\Checkmo::class, OfflineForms\Checkmo::class, 'Magento_OfflinePayments::form/checkmo.phtml'],
        'free' => [Free::class, PaymentForm::class, ''],
        'purchaseorder' => [OfflineMethods\Purchaseorder::class, OfflineForms\Purchaseorder::class, 'Magento_OfflinePayments::form/purchaseorder.phtml'],
        self::BILLING_AGREEMENT => [Agreement::class, AgreementForm::class, 'Magento_Paypal::payment/form/billing/agreement.phtml'],
    ];

    /**
     * @param array<string, array{class: string, template: string, field: string}> $balanceControls Blocks other
     *        modules add to the payment methods (Adobe Commerce store credit and reward points), by layout name. Each
     *        stock template prints one checkbox named `payment[field]`, or nothing when Magento does not offer it.
     */
    public function __construct(
        private readonly OrderQuoteProducts $context,
        private readonly OrderQuoteShipping $shipping,
        private readonly StoreManagerInterface $stores,
        private readonly DesignInterface $design,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly array $balanceControls = []
    ) {
    }

    public function getQuote(): ?Quote
    {
        $quote = $this->context->getQuote();
        if (!$quote || !$quote->getAllVisibleItems() || !$quote->getBillingAddress()->getId()) {
            return null;
        }
        if ($quote->isVirtual()) {
            $previousStore = $this->stores->getStore()->getId();
            $this->stores->setCurrentStore($quote->getStoreId());
            try {
                return $quote->getBillingAddress()->validate() === true ? $quote : null;
            } finally {
                $this->stores->setCurrentStore($previousStore);
            }
        }

        if (!$this->shipping->getQuote()) {
            return null;
        }
        $address = $quote->getShippingAddress();
        $rate = $address->getShippingRateByCode($address->getShippingMethod() ?: '');
        return $rate instanceof Rate && !$rate->getErrorMessage()
            && $this->shipping->isActiveCarrier($rate, (int) $quote->getStoreId())
            && (!$this->shipping->usesPickup($rate) || $this->shipping->pickup()->selected($quote)) ? $quote : null;
    }

    public function methods(Quote $quote, ThemeInterface $theme): ?array
    {
        $previousStore = $this->stores->getStore()->getId();
        $this->stores->setCurrentStore($quote->getStoreId());
        try {
            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => OrderPaymentPage::HANDLE]);
            $update->load(['admin-1column', 'default', 'sales_order_create_load_block_billing_method']);
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            $wrapper = $layout->getBlock('billing_method');
            $form = $layout->getBlock(self::FORM);
            $children = $layout->getChildNames('billing_method');
            if (!$this->matches($wrapper, Method::class) || !$this->matches($form, Form::class)
                || $wrapper->getTemplate() !== 'Magento_Sales::order/create/abstract.phtml'
                || $form->getTemplate() !== 'Magento_Sales::order/create/billing/method/form.phtml'
                || !in_array(self::FORM, $children, true)
                || ($balances = $this->balances($layout, array_diff($children, [self::FORM]))) === null
            ) {
                return null;
            }
            $payment = $quote->getPayment();
            $selectedMethod = (string) $payment->getMethod();
            $methods = [];
            foreach ($form->getMethods() as $method) {
                $code = $method->getCode();
                $methodForm = $form->getChildBlock('payment.method.' . $code);
                if (!isset(self::METHODS[$code])) {
                    if (!$this->printsNoForm($methodForm, $layout)) {
                        $this->diagnostics->record('order-payment-method-unsupported', array_filter([
                            'method' => (string) $code,
                            'form' => is_object($methodForm) ? ltrim($methodForm::class, '\\') : '',
                            'template' => $methodForm instanceof AbstractBlock
                                ? (string) $methodForm->getTemplate() : '',
                        ]));
                        return null;
                    }
                    $methods[$code] = ['label' => (string) $method->getTitle(), 'instructions' => [], 'field' => null];
                    continue;
                }
                [$model, $formType, $template] = self::METHODS[$code];
                if (!$this->matches($method, $model) || !$this->matches($methodForm, $formType)
                    || (string) $methodForm->getTemplate() !== $template
                    || $layout->getChildNames($methodForm->getNameInLayout())
                ) {
                    return null;
                }
                $selected = $code === $selectedMethod;
                $field = null;
                if ($code === 'purchaseorder') {
                    $field = [
                        'name' => 'po_number', 'label' => __('Purchase Order Number'), 'maxlength' => 255,
                        'value' => $selected ? (string) $payment->getPoNumber() : '',
                    ];
                } elseif ($code === self::BILLING_AGREEMENT) {
                    $name = AbstractAgreement::TRANSPORT_BILLING_AGREEMENT_ID;
                    if ($methodForm->getTransportName() !== $name) {
                        return null;
                    }
                    $choices = $methodForm->getBillingAgreements();
                    $id = $selected ? (string) $payment->getAdditionalInformation($name) : '';
                    $field = [
                        'name' => $name, 'label' => __('Billing Agreement'), 'options' => $choices,
                        'value' => isset($choices[$id]) ? $id : '',
                    ];
                }
                $messages = match ($code) {
                    'banktransfer', 'cashondelivery' => [['label' => '', 'text' => (string) $methodForm->getInstructions()]],
                    'checkmo' => [
                        ['label' => __('Make Check payable to:'), 'text' => (string) $method->getPayableTo()],
                        ['label' => __('Send Check to:'), 'text' => (string) $method->getMailingAddress()],
                    ],
                    default => [],
                };
                $methods[$code] = [
                    'label' => (string) $method->getTitle(),
                    'instructions' => array_filter($messages, static fn (array $message): bool => $message['text'] !== ''),
                    'field' => $field,
                ];
            }
            if (array_diff($layout->getChildNames(self::FORM), array_keys($methods))) {
                return null;
            }
            $selected = isset($methods[$selectedMethod]) ? $selectedMethod : '';
            $field = $methods[$selected]['field'] ?? null;
            $value = $field['value'] ?? '';
            $ready = $selected !== '' && ($field === null || trim($value) !== '');
            $used = array_map(static fn (): string => '1', array_filter(array_column($balances, 'checked', 'field')));
            return [
                'methods' => $methods,
                'balances' => $balances,
                'selected' => $selected,
                'suggested' => (string) $form->getSelectedMethodCode(),
                'submission' => $ready ? ['method' => $selected] + ($field ? [$field['name'] => $value] : []) + $used : [],
                'detail' => !$ready || !$field ? '' : (string) (isset($field['options'])
                    ? __('Billing agreement %1', $field['options'][$value])
                    : __('Purchase order %1', $value)),
            ];
        } finally {
            $this->stores->setCurrentStore($previousStore);
        }
    }

    public function prepareMutation(Http $request): ?array
    {
        $raw = $this->context->checkedPost($request);
        if ($raw && ($raw['operation'] ?? null) === self::USE_BALANCE) {
            return $this->balanceMutation($raw);
        }
        if (!$raw || ($raw['operation'] ?? null) !== 'select_payment'
            || array_diff(array_keys($raw), [OrderQuoteProducts::TOKEN, 'form_key', 'operation', 'payment'])
            || !is_array($raw['payment'] ?? null) || !is_string($raw['payment']['method'] ?? null)
            || !($quote = $this->getQuote())
        ) {
            return null;
        }
        $posted = $raw['payment'];
        $method = $posted['method'];
        $offer = $this->methods($quote, $this->design->getDesignTheme())['methods'][$method] ?? null;
        $field = $offer['field'] ?? null;
        if ($offer === null || array_diff(array_keys($posted), $field ? ['method', $field['name']] : ['method'])) {
            return null;
        }

        $payload = ['form_key' => $raw['form_key'], 'order' => ['payment_method' => $method]];
        $payment = $quote->getPayment();
        if ($field) {
            $payload['payment'] = $this->paymentData($field, $posted, $payment);
        }
        if ($method !== self::BILLING_AGREEMENT && $payment->getMethod() === self::BILLING_AGREEMENT
        ) {
            $payload['payment']['additional_information'] = array_diff_key(
                $payment->getAdditionalInformation(),
                array_flip([AbstractAgreement::TRANSPORT_BILLING_AGREEMENT_ID, AbstractAgreement::PAYMENT_INFO_REFERENCE_ID])
            );
        }
        return $payload;
    }

    /**
     * Magento's store credit and reward point checkboxes reload the totals with only their own payment field.
     */
    private function balanceMutation(array $raw): ?array
    {
        $posted = $raw['payment'] ?? null;
        if (array_diff(array_keys($raw), [OrderQuoteProducts::TOKEN, 'form_key', 'operation', 'payment'])
            || !is_array($posted) || count($posted) !== 1 || !in_array(reset($posted), ['0', '1'], true)
            || !($quote = $this->getQuote())
        ) {
            return null;
        }
        $field = (string) key($posted);
        $offered = $this->methods($quote, $this->design->getDesignTheme())['balances'] ?? [];
        if (!in_array($field, array_column($offered, 'field'), true)) {
            return null;
        }
        return ['form_key' => $raw['form_key'], 'payment' => [$field => $posted[$field]]];
    }

    /**
     * Returns the balance controls Magento prints, or null when a block or its markup is not the stock one.
     */
    private function balances(LegacyLayout $layout, array $names): ?array
    {
        $balances = [];
        foreach ($names as $name) {
            $definition = $this->balanceControls[$name] ?? null;
            $block = $layout->getBlock($name);
            $control = $definition && $this->matches($block, $definition['class'])
                && $block->getTemplate() === $definition['template'] && !$layout->getChildNames($name)
                ? $this->balanceControl((string) $block->toHtml(), $definition['field']) : null;
            if ($control === null) {
                $this->diagnostics->record('order-payment-block-unsupported', ['block' => (string) $name]);
                return null;
            }
            if ($control) {
                $balances[$name] = $control;
            }
        }
        return $balances;
    }

    /**
     * Reads the one checkbox a stock balance template prints. Empty markup means Magento hides the control.
     */
    public function balanceControl(string $html, string $field): ?array
    {
        if (trim($html) === '') {
            return [];
        }
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>', LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $xpath = new \DOMXPath($document);
        foreach (iterator_to_array($xpath->query('//script')) as $script) {
            $script->parentNode->removeChild($script);
        }
        $controls = $xpath->query('//input|//select|//textarea|//button|//a|//form|//iframe|//object|//embed');
        $labels = $xpath->query('//label');
        $input = $controls->item(0);
        $id = $input instanceof \DOMElement ? $input->getAttribute('id') : '';
        if ($controls->length !== 1 || $labels->length !== 1 || $input->nodeName !== 'input'
            || strtolower($input->getAttribute('type')) !== 'checkbox' || $input->getAttribute('value') !== '1'
            || $input->getAttribute('name') !== 'payment[' . $field . ']' || $id === ''
            || $labels->item(0)->getAttribute('for') !== $id
        ) {
            return null;
        }
        $label = trim((string) preg_replace('/\s+/u', ' ', $labels->item(0)->textContent));
        return $label === '' ? null : ['field' => $field, 'label' => $label, 'checked' => $input->hasAttribute('checked')];
    }

    private function paymentData(array $field, array $posted, Quote\Payment $payment): array
    {
        $name = $field['name'];
        $value = $posted[$name] ?? null;
        if (isset($field['options'])) {
            if (!is_string($value) || !isset($field['options'][$value])) {
                throw new InputException(__('Select an available billing agreement.'));
            }
            // LoadBlock saves quote payment data. Magento imports the selected agreement when placing the order.
            return [$name => $value, 'additional_information' => array_replace($payment->getAdditionalInformation(), [
                $name => $value, AbstractAgreement::PAYMENT_INFO_REFERENCE_ID => (string) $field['options'][$value],
            ])];
        }
        if (!is_string($value) || trim($value) === '' || !mb_check_encoding($value, 'UTF-8')
            || mb_strlen($value, 'UTF-8') > $field['maxlength'] || preg_match('/[\x00-\x1F\x7F]/', $value)
        ) {
            throw new InputException(__('Enter a purchase order number of up to 255 characters.'));
        }
        return [$name => $value];
    }

    /**
     * True for a method form that is Magento's stock form block without a template or children: it prints nothing.
     *
     * Magento's own page then shows only the method's radio and posts only `payment[method]`, which is all the native
     * page offers too. Any other form block (its own class, a template, children, or output) keeps the original page.
     *
     * @param mixed $methodForm
     * @param LayoutInterface $layout
     * @return bool
     */
    public function printsNoForm(mixed $methodForm, LayoutInterface $layout): bool
    {
        return $this->matches($methodForm, PaymentForm::class) && (string) $methodForm->getTemplate() === ''
            && !$layout->getChildNames((string) $methodForm->getNameInLayout())
            && trim((string) $methodForm->toHtml()) === '';
    }

    private function matches(mixed $subject, string $class): bool
    {
        return $subject instanceof $class && in_array($subject::class, [$class, $class . '\\Interceptor'], true);
    }
}
