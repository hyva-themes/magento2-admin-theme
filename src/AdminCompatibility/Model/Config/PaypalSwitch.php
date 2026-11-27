<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config;

use Magento\Config\Model\Config\Source\Yesno;
use Magento\Framework\Data\Form\Element\Fieldset;
use Magento\Framework\Data\Form\Element\Select;
use Magento\Framework\Filesystem\Io\File;
use Magento\Paypal\Block\Adminhtml\System\Config\Field\Enable\Bml;
use Magento\Paypal\Block\Adminhtml\System\Config\Field\Enable\BmlApi;
use Magento\Paypal\Block\Adminhtml\System\Config\Field\Enable\Express;
use Magento\Paypal\Block\Adminhtml\System\Config\Field\Enable\InContextApi;
use Magento\Paypal\Block\Adminhtml\System\Config\Field\Enable\Payment;

class PaypalSwitch
{
    public const STANDARD_SOLUTIONS = ['wps_express', 'wps_other'];
    private const PAYMENT_EVENT = "[data-enable='payment']";
    private const DISABLE = ['event' => 'deactivate-rule', 'argument' => []];
    private const CANADIAN_GATEWAYS = [
        'paypal_payflowpro_ca' => ['paypal_payflow_required', PaypalActivation::PAYFLOW, 'payment/payflowpro/active'],
        'wpp_ca' => ['paypal_payflow_required', PaypalActivation::PAYFLOW, 'payment/paypal_payment_pro/active'],
        PaypalActivation::LINK_METHOD => ['payflow_link_required', PaypalActivation::LINK, 'payment/payflow_link/active'],
    ];
    private const LINK_DEACTIVATION = ['paypalExpressMarkDisable', 'paypalExpressUnlockConfiguration'];

    public function __construct(
        private readonly PreparedFormFactory $formFactory,
        private readonly File $fileIo
    ) {
    }

    public function getAction(
        string $method,
        array $groups,
        array $rules,
        array $enable,
        bool $sharedUsBundle
    ): ?array {
        $source = $this->fileIo->getPathInfo(end($groups))['basename'] ?? '';
        $standard = in_array($source, self::STANDARD_SOLUTIONS, true);
        $canadian = isset(self::CANADIAN_GATEWAYS[$source], self::CANADIAN_GATEWAYS[$method]);
        if (!$standard && !$canadian && !$sharedUsBundle) {
            return null;
        }
        $solution = $rules[$source] ?? [];
        $predicate = $enable['predicate'] ?? [];
        $deactivate = $solution['events'][self::PAYMENT_EVENT]['deactivate-rule'] ?? [];
        if (($predicate['argument'][$source] ?? null) !== $source || empty($predicate['message'])
            || ($rules[$method]['relations'][$source]['disable'] ?? []) !== [['event' => 'activate-rule', 'argument' => []]]
            || ($deactivate['value'] ?? null) !== '0' || !empty($deactivate['include']) || !empty($deactivate['predicate'])
        ) {
            return null;
        }
        if ($sharedUsBundle) {
            return [
                'groups' => $groups,
                'field' => PaypalActivation::US_BUNDLED_METHODS[$source]
                    ?? ['payflow_link_required', PaypalActivation::LINK, 'payment/payflow_link/active'],
                'companion' => null,
                'message' => (string) $predicate['message'],
            ];
        }
        $link = $source === PaypalActivation::LINK_METHOD;
        $actions = [];
        $related = [];
        foreach ($solution['relations'] ?? [] as $target => $types) {
            foreach ($types as $type => $events) {
                foreach ($events as $event) {
                    if ($event['event'] !== 'deactivate-rule') {
                        continue;
                    }
                    if ($link && $target === PaypalActivation::CANADIAN_EXPRESS
                        && in_array($type, self::LINK_DEACTIVATION, true) && ($event['argument'][$method] ?? null) === $method
                        && !isset($related[$type])
                    ) {
                        $related[$type] = true;
                        continue;
                    }
                    if ($target !== ':self' || $event !== self::DISABLE || isset($actions[$type])) {
                        return null;
                    }
                    $actions[$type] = true;
                }
            }
        }
        $credit = $source === 'wps_express';
        $expected = match (true) {
            $credit => ['simpleDisable', 'paypalBmlDisable', 'paypalHideSortOrder'],
            $link => ['simpleDisable', 'payflowExpressDisable'],
            default => ['simpleDisable'],
        };
        if (count($actions) !== count($expected) || array_diff($expected, array_keys($actions))
            || ($link && array_diff(self::LINK_DEACTIVATION, array_keys($related)))
        ) {
            return null;
        }

        $field = self::CANADIAN_GATEWAYS[$source] ?? ['express_checkout_required', 'enable_express_checkout', 'payment/wps_express/active'];
        $companion = match (true) {
            $credit => ['enable_express_checkout_bml', 'payment/wps_express_bml/active', BmlApi::class],
            $link => ['enable_express_checkout', 'payment/payflow_express/active', Express::class],
            default => null,
        };
        return ['groups' => $groups, 'field' => $field, 'companion' => $companion, 'message' => (string) $predicate['message']];
    }

    public function prepare(array $action): ?array
    {
        $group = end($action['groups']);
        [$setupId, $primary, $path] = $action['field'];
        $setup = $group . '/' . $setupId;
        $paths = array_fill_keys($action['groups'], []);
        $paths[$setup] = [$primary => true];
        $companion = $action['companion'];
        if ($companion !== null) {
            $paths[$setup][$companion[0]] = true;
        }
        $form = $this->formFactory->create(['data' => ['section' => 'payment', 'included_group_paths' => $paths]]);
        $form->initForm();
        $fieldset = $form->getForm()->getElement(str_replace('/', '_', $group));
        $source = $this->getField($form, $setup . '/' . $primary, $path, Payment::class);
        $label = $fieldset instanceof Fieldset ? trim((string) $fieldset->getLegend()) : '';
        if ($label === '' || $source === null || (string) $source->getValue() !== '1' || $this->inherits($source)) {
            return null;
        }
        $fields = [$source->getName()];
        if ($companion !== null) {
            [$id, $configPath, $renderer] = $companion;
            $dependent = $this->getField($form, $setup . '/' . $id, $configPath, $renderer);
            if ($dependent === null) {
                return null;
            }
            $fields[] = $dependent->getName();
        }
        return ['fields' => $fields, 'label' => $label, 'message' => $action['message']];
    }

    public function prepareStandaloneExpress(bool $us): ?array
    {
        $section = $us ? 'payment_us' : 'payment_ca';
        $group = $us ? $section . '/paypal_alternative_payment_methods/' . PaypalActivation::US_EXPRESS
            : $section . '/' . PaypalActivation::CANADIAN_EXPRESS;
        $setup = $group . '/express_checkout_required';
        $primary = 'enable_express_checkout';
        $context = 'enable_in_context_checkout';
        $form = $this->formFactory->create(['data' => [
            'section' => 'payment',
            'included_group_paths' => [
                $section . '/other_payment_methods' => [],
                $group => [],
                $setup => [$primary => true, $context => true],
            ],
        ]]);
        $form->initForm();
        $express = $this->getField($form, $setup . '/' . $primary, 'payment/paypal_express/active', Payment::class);
        $inContext = $this->getField($form, $setup . '/' . $context, 'payment/paypal_express/in_context', InContextApi::class);
        if ($express === null || $inContext === null) {
            return null;
        }

        $inherits = $this->inherits($express);
        $enabled = (string) $express->getValue() === '1';
        if ($inherits && $enabled) {
            return null;
        }
        $fields = $inherits ? [] : [$express->getName()];
        $fields[] = $inContext->getName();

        return ['fields' => $fields, 'enabled' => $enabled];
    }

    public function prepareSharedExpress(bool $withCredit): ?array
    {
        $parent = 'payment_us/paypal_payment_gateways';
        $group = $parent . '/' . PaypalActivation::US_LINK_METHOD;
        $setup = $group . '/payflow_link_required';
        $expressId = 'enable_express_checkout';
        $creditId = 'enable_express_checkout_bml';
        $form = $this->formFactory->create(['data' => [
            'section' => 'payment',
            'included_group_paths' => [
                'payment_us/other_paypal_payment_solutions' => [],
                $parent => [],
                $group => [],
                $setup => [$expressId => true, $creditId => true],
            ],
        ]]);
        $form->initForm();
        $express = $this->getField($form, $setup . '/' . $expressId, 'payment/payflow_express/active', Express::class);
        $credit = $withCredit
            ? $this->getField($form, $setup . '/' . $creditId, 'payment/payflow_express_bml/active', Bml::class)
            : null;
        return $express === null || ($withCredit && $credit === null)
            ? null
            : ['express' => $express->getName(), 'credit' => $credit?->getName()];
    }

    private function inherits(Select $field): bool
    {
        return $field->getInherit() && ($field->getCanUseDefaultValue() || $field->getCanUseWebsiteValue()
            || $field->getCanRestoreToDefault());
    }

    private function getField(PreparedForm $form, string $path, string $configPath, string $renderer): ?Select
    {
        $id = str_replace('/', '_', $path);
        $field = $form->getForm()->getElement($id);
        if (!$field instanceof Select || $form->getFieldPath($id) !== $configPath
            || $field->getDisabled() || $field->getReadonly() || $field->getIsDisableInheritance()
        ) {
            return null;
        }
        $config = $field->getFieldConfig();
        return ltrim($config['frontend_model'] ?? '', '\\') === $renderer
            && ltrim($config['source_model'] ?? '', '\\') === Yesno::class && empty($config['backend_model'])
            ? $field : null;
    }
}
