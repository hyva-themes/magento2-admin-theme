<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config;

use Magento\Config\Block\System\Config\Form\Field\Heading;
use Magento\Config\Block\System\Config\Form\Fieldset;
use Magento\Config\Model\Config\Backend\Encrypted;
use Magento\Config\Model\Config\Structure\Element\AbstractComposite;
use Magento\Config\Model\Config\Structure\Element\Field;
use Magento\Config\Model\Config\Structure\Element\Group;
use Magento\Config\Model\Config\Structure\Element\Section;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Filesystem\Io\File;
use Magento\Paypal\Block\Adminhtml\System\Config\ApiWizard;
use Magento\Paypal\Block\Adminhtml\System\Config\Fieldset\Expanded;
use Magento\Paypal\Block\Adminhtml\System\Config\Fieldset\Payment;
use Magento\Paypal\Model\System\Config\Backend\Cert;

class PaymentSection
{
    public const COUNTRY = 'paypal_country';
    public const INHERIT = 'paypal_default_country';

    private const OFFLINE_METHODS = ['free', 'checkmo', 'banktransfer', 'cashondelivery', 'purchaseorder'];
    private const MERCHANT_FIELDSET = Expanded::class;
    private const PAYPAL_PAYMENT = Payment::class;
    private const EXPRESS_GROUPS = ['express_checkout_us', 'express_checkout_gb', 'express_checkout_de', 'express_checkout_other'];
    private const EXPRESS_SETTINGS_PATH = '(?:express_checkout_(?:us|gb|de|other)|paypal_group_all_in_one/wps_(?:express|other))/settings_ec';
    private const NESTED_EXPRESS_GROUPS = [
        'express_checkout_billing_agreement' => 'payment/paypal_billing_agreement/',
        'express_checkout_frontend' => 'paypal/style/',
    ];
    private const PAYMENT_PRO_ACTIVE = 'payment/paypal_payment_pro/active';
    private const PAYMENTS_PRO_ALIASES = ['wpp_usuk', 'wpp_ca'];
    private const GATEWAY_METHODS = [
        'payment_us/paypal_payment_gateways/payflow_link_us' => 'payflow_link',
        'payment_ca/paypal_payment_gateways/payflow_link_ca' => 'payflow_link',
        'payment_us/paypal_group_all_in_one/payflow_advanced' => 'payflow_advanced',
        'payment_us/paypal_payment_gateways/paypal_payflowpro_with_express_checkout' => 'payflowpro',
        'payment_ca/paypal_payment_gateways/paypal_payflowpro_ca' => 'payflowpro',
        'payment_au/paypal_payment_gateways/paypal_payflowpro_au' => 'payflowpro',
        'payment_nz/paypal_payment_gateways/paypal_payflowpro_nz' => 'payflowpro',
        'payment_us/paypal_group_all_in_one/wpp_usuk' => 'payflowpro',
        'payment_ca/paypal_payment_gateways/wpp_ca' => 'payflowpro',
        'payment_gb/paypal_group_all_in_one/payments_pro_hosted_solution_with_express_checkout' => 'hosted_pro',
        'payment_au/paypal_group_all_in_one/payments_pro_hosted_solution_au' => 'hosted_pro',
        'payment_jp/paypal_group_all_in_one/payments_pro_hosted_solution_jp' => 'hosted_pro',
        'payment_fr/paypal_group_all_in_one/payments_pro_hosted_solution_fr' => 'hosted_pro',
        'payment_it/paypal_group_all_in_one/payments_pro_hosted_solution_it' => 'hosted_pro',
        'payment_es/paypal_group_all_in_one/payments_pro_hosted_solution_es' => 'hosted_pro',
        'payment_hk/paypal_group_all_in_one/payments_pro_hosted_solution_hk' => 'hosted_pro',
    ];
    private const GATEWAY_GROUPS = [
        'payflow_link' => 'settings_payflow_link',
        'payflow_advanced' => 'settings_payments_advanced',
        'payflowpro' => 'settings_paypal_payflow',
        'hosted_pro' => 'pphs_settings',
    ];
    private const PAYFLOW_PRO_AVS = 'paypal_payflow_avs_check';
    private const EXPRESS_API = 'express_checkout_required_express_checkout';
    private const HOSTED_API = 'pphs_required_settings_pphs';
    private const CREDENTIAL_FIELDS = [
        'business_account' => ['text', 'paypal/general/business_account'],
        'api_authentication' => ['select', 'paypal/wpp/api_authentication'],
        'api_username' => ['obscure', 'paypal/wpp/api_username', Encrypted::class],
        'api_password' => ['obscure', 'paypal/wpp/api_password', Encrypted::class],
        'api_signature' => ['obscure', 'paypal/wpp/api_signature', Encrypted::class],
        'api_cert' => ['file', 'paypal/wpp/api_cert', Cert::class],
        'sandbox_flag' => ['select', 'paypal/wpp/sandbox_flag'],
        'buyer_country' => ['select', 'payment/paypal_express/buyer_country'],
        'use_proxy' => ['select', 'paypal/wpp/use_proxy'],
        'proxy_host' => ['text', 'paypal/wpp/proxy_host'],
        'proxy_port' => ['text', 'paypal/wpp/proxy_port'],
    ];
    private const EXPRESS_SETTLEMENT = 'express_checkout_settlement_report';
    private const SETTLEMENT_GROUPS = [
        self::EXPRESS_SETTLEMENT,
        'payflow_link_settlement_report',
        'settlement_report',
        'paypal_payflow_settlement_report',
        'pphs_settlement_report',
    ];
    private const SETTLEMENT_FIELDS = [
        'ftp_login' => 'obscure',
        'ftp_password' => 'obscure',
        'ftp_sandbox' => 'select',
        'ftp_ip' => 'text',
        'ftp_path' => 'text',
        'active' => 'select',
        'schedule' => 'select',
        'time' => 'time',
    ];

    public function __construct(
        private readonly RendererRegistry $renderers,
        private readonly PaypalActivation $activation,
        private readonly PaypalSwitch $switch,
        private readonly File $fileIo
    ) {
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared config metadata helper without a service dependency.
    public static function getCountryParameters(RequestInterface $request): array
    {
        $country = $request->getParam(self::COUNTRY);
        if (!is_string($country) || !preg_match('/\A[a-zA-Z]{2}\z/', $country)) {
            return [];
        }

        return [self::COUNTRY => strtoupper($country)]
            + (in_array($request->getParam(self::INHERIT), ['1', 1], true) ? [self::INHERIT => '1'] : []);
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared config metadata helper without a service dependency.
    public static function supportsSharedExpressField(array $field): bool
    {
        $configPath = $field['config_path'] ?? '';
        $path = $field['path'] ?? '';
        if (!in_array($field['shared'] ?? null, ['1', 1, true], true)
            || !preg_match('~/' . self::EXPRESS_SETTINGS_PATH . '(?<advanced>/settings_ec_advanced(?:/.*)?)?$~D', $path, $matches)
        ) {
            return false;
        }

        $nested = explode('/', $matches['advanced'] ?? '')[2] ?? '';
        if ($nested === '') {
            return str_starts_with($configPath, 'payment/paypal_express/') || $configPath === 'paypal/wpp/button_flavor';
        }

        return isset(self::NESTED_EXPRESS_GROUPS[$nested]) && str_starts_with($configPath, self::NESTED_EXPRESS_GROUPS[$nested]);
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared config metadata helper without a service dependency.
    public static function supportsSharedGatewayField(array $field): bool
    {
        if (!in_array($field['shared'] ?? null, ['0', '1', 0, 1, false, true], true)) {
            return false;
        }

        $path = $field['path'] ?? '';
        $method = implode('/', array_slice(explode('/', $path), 0, 3));
        $family = self::GATEWAY_METHODS[$method] ?? null;
        if ($family === null) {
            return false;
        }

        $group = self::GATEWAY_GROUPS[$family];
        $basic = $method . '/' . $group;
        $advanced = $basic . '/' . $group . '_advanced';

        return ($path === $basic || $path === $advanced
                || ($family === 'payflowpro' && $path === $advanced . '/' . self::PAYFLOW_PRO_AVS))
            && self::isGatewaySetting($field, $family);
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared config metadata helper without a service dependency.
    public static function supportsSharedSettlementField(array $field): bool
    {
        if (!in_array($field['shared'] ?? null, ['1', 1, true], true)
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Match the final component of the Magento config path.
            || !in_array(basename($field['path'] ?? ''), self::SETTLEMENT_GROUPS, true)
        ) {
            return false;
        }

        $id = $field['id'] ?? '';
        if (in_array($id, ['heading_sftp', 'heading_schedule'], true)) {
            return ltrim($field['frontend_model'] ?? '', '\\') === Heading::class;
        }
        $prefix = 'settlement_reports_';
        $name = str_starts_with($id, $prefix) ? substr($id, strlen($prefix)) : '';
        $type = self::SETTLEMENT_FIELDS[$name] ?? null;
        return $type !== null && ($field['type'] ?? null) === $type
            && ($field['config_path'] ?? '') === 'paypal/fetch_reports/' . $name
            && ($type !== 'obscure' || ltrim($field['backend_model'] ?? '', '\\') === Encrypted::class);
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared config metadata helper without a service dependency.
    public static function supportsSharedCredentialField(array $field): bool
    {
        $path = $field['path'] ?? '';
        if (!in_array($field['shared'] ?? null, ['1', 1, true], true)
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Match the final component of the Magento config path.
            || !in_array(basename($path), [self::EXPRESS_API, self::HOSTED_API], true)
            || !empty($field['frontend_model'])
        ) {
            return false;
        }

        $expected = self::CREDENTIAL_FIELDS[$field['id'] ?? ''] ?? null;
        return $expected !== null && ($field['type'] ?? 'text') === $expected[0]
            && ($field['config_path'] ?? '') === $expected[1]
            && ltrim($field['backend_model'] ?? '', '\\') === ($expected[2] ?? '');
    }

    public function normaliseExpressDependencies(string $path, array $dependencies): array
    {
        if (!$dependencies) {
            return $dependencies;
        }

        $prefix = str_replace('/', '_', $path) . '_';
        $pathInfo = $this->fileIo->getPathInfo($path);
        $solution = $this->fileIo->getPathInfo($pathInfo['dirname'] ?? '')['basename'];
        $bundled = PaypalActivation::US_BUNDLED_METHODS[$solution] ?? null;
        if ($bundled && $bundled[1] === PaypalActivation::PAYFLOW && $pathInfo['basename'] === $bundled[0]) {
            $original = $prefix . 'enable_express_checkout_bml';
            $current = $prefix . PaypalActivation::PRO_CREDIT;
            return array_values(array_filter($dependencies, static fn (array $rule): bool =>
                $rule['id'] !== $original || !in_array(['id' => $current] + $rule, $dependencies, true)));
        }
        if (!preg_match(
            '~/' . self::EXPRESS_SETTINGS_PATH . '/settings_ec_advanced/express_checkout_frontend/(?<page>product|cart|mini_cart)_page_button$~D',
            $path,
            $matches
        )) {
            return $dependencies;
        }

        $original = $prefix . 'checkout_page_button_';
        $current = $prefix . $matches['page'] . '_page_button_';

        // Magento retains both the inherited and the actual sibling rule on these groups.
        foreach ($dependencies as $index => $rule) {
            if (str_starts_with($rule['id'], $original)
                && in_array(['id' => $current . substr($rule['id'], strlen($original))] + $rule, $dependencies, true)
            ) {
                unset($dependencies[$index]);
            }
        }

        return array_values($dependencies);
    }

    public function getGroups(Section $section, PreparedForm $form): array
    {
        $paths = [];
        $partial = false;
        $active = $this->activation->activeSolutions($section, $form);
        $express = !$form->getConfigValue('payment/payflow_express/active')
            && !array_diff_key($active, array_fill_keys([...self::EXPRESS_GROUPS, ...PaypalSwitch::STANDARD_SOLUTIONS], true));
        $standard = $express ? $this->getActiveStandardSettings($section, $active) : [];
        $requested = $form->getRequest()->getParam('group');
        foreach ($section->getChildren() as $group) {
            if ($this->isNativeMethodGroup($group)) {
                $this->addGroup($paths, $group);
            } elseif ($this->isMerchantGroup($group)) {
                $paths[$group->getPath()] = true;
            } elseif ($group->getId() === 'other_payment_methods' && $group->getFrontendModel() === Fieldset::class) {
                foreach ($group->getChildren() as $method) {
                    if ($this->isNativeMethodGroup($method)) {
                        $paths[$group->getPath()] = true;
                        $this->addGroup($paths, $method);
                        continue;
                    }
                    $partial = true;
                    if (!$express || !($settings = $this->getExpressSettings($method))) {
                        continue;
                    }
                    if ($standard && in_array($requested, array_map(
                        static fn (string $path): string => str_replace('/', '_', explode('/', $path, 2)[1]),
                        array_keys($settings)
                    ), true)) {
                        $standard = [];
                    }
                    // Both methods post the same configuration paths. Keep one set plus the standalone setup.
                    if (!$standard || $this->getGroup($method, 'express_checkout_required', self::MERCHANT_FIELDSET)) {
                        $paths[$group->getPath()] = true;
                        $paths += $standard ? [$method->getPath() => true] : $settings;
                    }
                }
            } elseif ($group->getId() === 'other_paypal_payment_solutions' && $group->getFrontendModel() === Fieldset::class) {
                $paths += $this->getGatewaySettings($group, $form);
                $partial = true;
            } else {
                $partial = true;
            }
        }

        $paths += $standard;
        $settlement = $this->sharedSettings($this->settlementGroups($section, $paths), $form, self::EXPRESS_SETTLEMENT);
        $paths += $settlement['paths'] ?? [];
        $credentials = $this->sharedSettings(
            $this->credentialGroups($section, $paths, $active),
            $form,
            self::EXPRESS_API
        );
        [$payflow, $activationLinks] = $this->getPayflowActivation($section, $paths, $form, $active);
        $standardSetup = $express ? $this->getStandardActivation($section, $active) : null;
        if ($standardSetup !== null) {
            $setup = $this->fileIo->getPathInfo($standardSetup['path'])['dirname'];
            $group = str_replace('/', '_', explode('/', $setup, 2)[1]);
            $api = str_replace('/', '_', explode('/', $standardSetup['path'], 2)[1]);
            $paths += $standardSetup['parents'] + [$setup => []];
            $activationLinks[str_replace('/', '_', $setup)] = [
                'group' => $group,
                'field' => $standardSetup['activation']['controlField'],
            ];
            if ($requested === $group || $requested === $api) {
                $credentials = $standardSetup;
            }
        }
        $chosen = $payflow ?? $credentials;
        $activation = $chosen['activation'] ?? null;
        if (isset($activation['switch'])) {
            $activation['switch'] = $this->switch->prepare($activation['switch']);
            if ($activation['switch'] === null) {
                $activation = null;
            }
        }
        if (!empty($activation['standaloneRegion'])) {
            $activation['standalone'] = $this->switch->prepareStandaloneExpress($activation['standaloneRegion'] === 'US');
            if ($activation['standalone'] === null) {
                $activation = null;
            } elseif ($activation['bundled'] === null) {
                $setupPath = $this->fileIo->getPathInfo($chosen['path'])['dirname'];
                $methodPath = $this->fileIo->getPathInfo($setupPath)['dirname'];
                $activation['sharedExpress'] = $this->switch->prepareSharedExpress(
                    $this->fileIo->getPathInfo($methodPath)['basename'] === 'wpp_usuk'
                );
                if ($activation['sharedExpress'] === null) {
                    $activation = null;
                }
            }
        }
        $paths += $credentials['paths'] ?? [];
        if ($activation !== null) {
            $setupPath = $this->fileIo->getPathInfo($chosen['path'])['dirname'];
            $paths[$setupPath] = $activation['fields'];
            unset($activationLinks[str_replace('/', '_', $setupPath)]);
        }
        $this->deduplicateMerchantEmail($paths, $credentials['path'] ?? null, $form->getRequest()->getParam('group'));

        return ['paths' => $paths, 'partial' => $partial, 'activation' => $activation, 'activationLinks' => $activationLinks];
    }

    private function getPayflowActivation(Section $section, array $paths, PreparedForm $form, array $active): array
    {
        $requested = $form->getRequest()->getParam('group');
        $choice = null;
        $links = [];
        $standaloneEnabled = (bool) $form->getConfigValue('payment/paypal_express/active');
        foreach ($this->payflowActivationGroups($section, $paths, $active, $standaloneEnabled) as $candidate) {
            $setup = $this->fileIo->getPathInfo($candidate['path'])['dirname'];
            $methodPath = $this->fileIo->getPathInfo($setup)['dirname'];
            $method = $this->fileIo->getPathInfo($methodPath)['basename'];
            $group = str_replace('/', '_', explode('/', $setup, 2)[1]);
            $links[str_replace('/', '_', $setup)] = [
                'group' => $group,
                'field' => $candidate['activation']['controlField'],
            ];
            if ($requested === $group || (!$requested && isset($active[$method]))) {
                $choice = $candidate;
            }
        }
        return [$choice, $links];
    }

    private function payflowActivationGroups(
        AbstractComposite $parent,
        array $paths,
        array $active,
        bool $standaloneEnabled
    ): \Generator {
        [$proSetup, $proCredentials] = PayflowCredentials::GROUPS['payflowpro'];
        [$linkSetup, $linkCredentials] = PayflowCredentials::GROUPS['payflow_link'];
        [$advancedSetup, $advancedCredentials] = PayflowCredentials::GROUPS['payflow_advanced'];
        foreach ($parent->getChildren() as $group) {
            if (!$group instanceof Group || !isset($paths[$group->getPath()])) {
                continue;
            }
            $credentialsId = match ($group->getId()) {
                $proSetup => $proCredentials,
                $linkSetup => $linkCredentials,
                $advancedSetup => $advancedCredentials,
                default => null,
            };
            if ($credentialsId === null) {
                yield from $this->payflowActivationGroups($group, $paths, $active, $standaloneEnabled);
                continue;
            }
            $credentials = $group->getPath() . '/' . $credentialsId;
            $conflicts = $active;
            $methodPath = $this->fileIo->getPathInfo($group->getPath())['dirname'];
            $method = $this->fileIo->getPathInfo($methodPath)['basename'];
            if (!$standaloneEnabled && ($credentialsId === $linkCredentials || isset(PaypalActivation::US_BUNDLED_METHODS[$method]))) {
                unset($conflicts[PaypalActivation::CANADIAN_EXPRESS], $conflicts[PaypalActivation::US_EXPRESS]);
            }
            if (isset($paths[$credentials]) && ($activation = $this->activation->prepare($group, $credentials, $conflicts))) {
                yield ['path' => $credentials, 'activation' => $activation];
            }
        }
    }

    private function deduplicateMerchantEmail(array &$paths, ?string $preferred, mixed $requested): void
    {
        $copies = array_filter($paths, static fn ($fields): bool => is_array($fields) && isset($fields['business_account']));
        $keep = isset($copies[$preferred ?? '']) ? $preferred : array_key_first($copies);
        foreach (array_keys($copies) as $path) {
            if ($requested === str_replace('/', '_', explode('/', $path, 2)[1])) {
                $keep = $path;
                break;
            }
        }
        foreach (array_keys($copies) as $path) {
            if ($path !== $keep) {
                unset($paths[$path]['business_account']);
            }
        }
    }

    private function sharedSettings(iterable $groups, PreparedForm $form, string $preferredGroup): array
    {
        $preferred = [];
        $requested = $form->getRequest()->getParam('group');
        foreach ($groups as $path => $settings) {
            foreach (array_keys($settings['paths']) as $candidate) {
                if ($requested === str_replace('/', '_', explode('/', $candidate, 2)[1])) {
                    return $settings;
                }
            }
            if (!$preferred || $this->fileIo->getPathInfo($path)['basename'] === $preferredGroup) {
                $preferred = $settings;
            }
        }

        return $preferred;
    }

    private function settlementGroups(AbstractComposite $parent, array $included): \Generator
    {
        foreach ($parent->getChildren() as $group) {
            if (!$group instanceof Group) {
                continue;
            }
            $path = $group->getPath();
            if (isset($included[$path])) {
                yield from $this->settlementGroups($group, $included);
            } elseif (in_array($group->getId(), self::SETTLEMENT_GROUPS, true)
                && !$group->shouldCloneFields() && !$group->getFrontendModel()
                && $this->supportsDirectFields($group, self::supportsSharedSettlementField(...))
            ) {
                yield $path => ['paths' => [$path => true]];
            }
        }
    }

    private function credentialGroups(AbstractComposite $parent, array $included, array $active): \Generator
    {
        foreach ($parent->getChildren() as $group) {
            if (!$group instanceof Group || !isset($included[$group->getPath()])) {
                continue;
            }
            $path = $group->getPath();
            $express = in_array($group->getId(), self::EXPRESS_GROUPS, true);
            if ($express || (self::GATEWAY_METHODS[$path] ?? null) === 'hosted_pro') {
                $setupId = $express ? 'express_checkout_required' : 'pphs_required_settings';
                $credentialsId = $express ? self::EXPRESS_API : self::HOSTED_API;
                $setup = $this->getGroup($group, $setupId, self::MERCHANT_FIELDSET);
                $credentials = $setup ? $this->getGroup($setup, $credentialsId, self::MERCHANT_FIELDSET) : null;
                if ($credentials && $this->supportsCredentials($credentials)) {
                    $credentialsPath = $credentials->getPath();
                    $activation = $this->activation->prepare($setup, $credentialsPath, $active);
                    yield $credentialsPath => [
                        'paths' => [
                            $setup->getPath() => [],
                            $credentialsPath => array_fill_keys(array_keys(self::CREDENTIAL_FIELDS), true),
                        ],
                        'path' => $credentialsPath,
                        'activation' => $activation,
                    ];
                }
                continue;
            }
            yield from $this->credentialGroups($group, $included, $active);
        }
    }

    private function supportsCredentials(Group $group): bool
    {
        $fields = [];
        foreach ($group->getChildren() as $element) {
            if (!$element instanceof Field) {
                return false;
            }
            $field = $element->getData();
            if ($element->getId() === 'api_wizard' && ltrim($element->getFrontendModel(), '\\') === ApiWizard::class) {
                continue;
            }
            if (!self::supportsSharedCredentialField($field) || !$this->renderers->resolve($field)) {
                return false;
            }
            $fields[$element->getId()] = true;
        }
        return isset(
            $fields['api_authentication'],
            $fields['api_username'],
            $fields['api_password'],
            $fields['api_signature'],
            $fields['api_cert']
        );
    }

    private function getGatewaySettings(Group $solutions, PreparedForm $form): array
    {
        $paths = [];
        $region = explode('/', $solutions->getPath(), 2)[0];
        $hasPaymentsProAlias = in_array($region, ['payment_us', 'payment_ca'], true);
        $preferPaymentsPro = $hasPaymentsProAlias && $this->prefersPaymentsPro($region, $form);
        foreach (['paypal_group_all_in_one', 'paypal_payment_gateways'] as $id) {
            $group = $this->getGroup($solutions, $id, self::MERCHANT_FIELDSET);
            foreach ($group?->getChildren() ?? [] as $child) {
                $family = $child instanceof Group ? (self::GATEWAY_METHODS[$child->getPath()] ?? null) : null;
                if ($family === null || $child->shouldCloneFields()
                    || ltrim($child->getFrontendModel(), '\\') !== self::PAYPAL_PAYMENT
                ) {
                    continue;
                }

                $activityPath = $child->getAttribute('activity_path');
                $alias = in_array($child->getId(), self::PAYMENTS_PRO_ALIASES, true);
                // Both regional Pro groups write the same config paths.
                if ($activityPath !== ($alias ? self::PAYMENT_PRO_ACTIVE : 'payment/' . $family . '/active')
                    || ($family === 'payflowpro' && $hasPaymentsProAlias && $alias !== $preferPaymentsPro)
                ) {
                    continue;
                }

                $settings = $this->getGatewayMethodSettings($child, $family);
                if ($settings) {
                    $paths += [$solutions->getPath() => true, $group->getPath() => true] + $settings
                        + $this->getPayflowCredentials($child, $family);
                }
            }
        }

        return $paths;
    }

    private function getPayflowCredentials(Group $gateway, string $family): array
    {
        if (!isset(PayflowCredentials::GROUPS[$family])) {
            return [];
        }
        [$setupId, $credentialsId] = PayflowCredentials::GROUPS[$family];
        $setup = $this->getGroup($gateway, $setupId, self::MERCHANT_FIELDSET);
        $credentials = $setup ? $this->getGroup($setup, $credentialsId, self::MERCHANT_FIELDSET) : null;
        if ($credentials === null) {
            return [];
        }
        $fields = [];
        foreach ($credentials->getChildren() as $field) {
            if (!$field instanceof Field || !PayflowCredentials::supports($field->getData())
                || !$this->renderers->resolve($field->getData())
            ) {
                return [];
            }
            $fields[$field->getId()] = true;
        }
        if (!isset($fields['partner'], $fields['vendor'], $fields['user'], $fields['pwd'])) {
            return [];
        }
        return [$setup->getPath() => [], $credentials->getPath() => $fields];
    }

    private function prefersPaymentsPro(string $region, PreparedForm $form): bool
    {
        $requested = $form->getRequest()->getParam('group');
        if (is_string($requested) && $requested !== '') {
            $prefix = $region . '/';
            foreach (self::GATEWAY_METHODS as $path => $family) {
                if ($family !== 'payflowpro' || !str_starts_with($path, $prefix)) {
                    continue;
                }
                $group = str_replace('/', '_', substr($path, strlen($prefix)));
                if ($requested === $group || str_starts_with($requested, $group . '_')) {
                    return in_array($this->fileIo->getPathInfo($path)['basename'], self::PAYMENTS_PRO_ALIASES, true);
                }
            }
        }

        return (bool) (string) $form->getConfigValue(self::PAYMENT_PRO_ACTIVE);
    }

    private function getGatewayMethodSettings(Group $method, string $family): array
    {
        $groupId = self::GATEWAY_GROUPS[$family];
        $allows = static fn (array $field): bool => self::isGatewaySetting($field, $family);
        $basic = $this->getGroup($method, $groupId, self::MERCHANT_FIELDSET);
        if (!$basic || !$this->supportsDirectFields($basic, $allows)) {
            return [];
        }

        $paths = [$method->getPath() => true, $basic->getPath() => true];
        $advanced = $this->getGroup($basic, $groupId . '_advanced', '');
        if ($advanced && $this->supportsDirectFields($advanced, $allows)) {
            $paths[$advanced->getPath()] = true;
            $avs = $family === 'payflowpro' ? $this->getGroup($advanced, self::PAYFLOW_PRO_AVS, '') : null;
            if ($avs && $this->supportsDirectFields($avs, $allows)) {
                $paths[$avs->getPath()] = true;
            }
        }

        return $paths;
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared config metadata helper without a service dependency.
    private static function isGatewaySetting(array $field, string $family): bool
    {
        $id = $field['id'] ?? '';
        if ($family === 'payflowpro' && in_array($id, ['heading_cc', 'heading_avs_settings'], true)) {
            return ltrim($field['frontend_model'] ?? '', '\\') === Heading::class;
        }
        $path = $family === 'payflowpro' && $id === 'payflowpro_cc_vault_title'
            ? 'payment/payflowpro_cc_vault/title' : 'payment/' . $family . '/' . $id;

        return $id !== '' && !in_array($id, ['active', 'partner', 'vendor', 'user', 'pwd'], true)
            && ($field['config_path'] ?? '') === $path
            && !in_array($field['type'] ?? null, ['password', 'obscure'], true);
    }

    private function getGroup(AbstractComposite $parent, string $id, string $renderer): ?Group
    {
        foreach ($parent->getChildren() as $group) {
            if ($group instanceof Group && $group->getId() === $id && !$group->shouldCloneFields()
                && ltrim($group->getFrontendModel(), '\\') === $renderer
            ) {
                return $group;
            }
        }

        return null;
    }

    private function getActiveStandardSettings(Section $section, array $active): array
    {
        $methodId = array_key_first($active);
        if (count($active) !== 1 || !in_array($methodId, PaypalSwitch::STANDARD_SOLUTIONS, true)) {
            return [];
        }

        [$method, $parents] = $this->getStandardMethod($section, $methodId);
        if ($method === null) {
            return [];
        }

        $settings = $this->getExpressSettings($method, PaypalSwitch::STANDARD_SOLUTIONS);
        return $settings ? $parents + $settings : [];
    }

    private function getStandardActivation(Section $section, array $active): ?array
    {
        [$method, $parents] = $this->getStandardMethod($section, PaypalActivation::STANDARD);
        $setup = $method ? $this->getGroup($method, 'express_checkout_required', self::MERCHANT_FIELDSET) : null;
        $credentials = $setup ? $this->getGroup($setup, self::EXPRESS_API, self::MERCHANT_FIELDSET) : null;
        if (!$credentials || !$this->supportsCredentials($credentials)) {
            return null;
        }

        $path = $credentials->getPath();
        $activation = $this->activation->prepare($setup, $path, $active);
        return $activation !== null ? [
            'parents' => $parents + [$method->getPath() => true],
            'paths' => [$path => array_fill_keys(array_keys(self::CREDENTIAL_FIELDS), true)],
            'path' => $path,
            'activation' => $activation,
        ] : null;
    }

    private function getStandardMethod(Section $section, string $id): array
    {
        $solutions = $this->getGroup($section, 'other_paypal_payment_solutions', Fieldset::class);
        $allInOne = $solutions ? $this->getGroup($solutions, 'paypal_group_all_in_one', self::MERCHANT_FIELDSET) : null;
        $method = $allInOne ? $this->getGroup($allInOne, $id, self::PAYPAL_PAYMENT) : null;
        return $method && $method->getAttribute('activity_path') === PaypalActivation::STANDARD_ACTIVE
            ? [$method, [$solutions->getPath() => true, $allInOne->getPath() => true]]
            : [null, []];
    }

    private function getExpressSettings(mixed $method, array $supported = self::EXPRESS_GROUPS): array
    {
        if (!$method instanceof Group || $method->shouldCloneFields()
            || !in_array($method->getId(), $supported, true)
            || ltrim($method->getFrontendModel(), '\\') !== self::PAYPAL_PAYMENT
        ) {
            return [];
        }

        foreach ($method->getChildren() as $settings) {
            if (!$settings instanceof Group || $settings->getId() !== 'settings_ec' || $settings->shouldCloneFields()
                || ltrim($settings->getFrontendModel(), '\\') !== self::MERCHANT_FIELDSET
                || !$this->supportsDirectFields($settings)
            ) {
                continue;
            }

            $paths = [$method->getPath() => true, $settings->getPath() => true];
            foreach ($settings->getChildren() as $advanced) {
                if (!$advanced instanceof Group || $advanced->getId() !== 'settings_ec_advanced'
                    || $advanced->getFrontendModel() || $advanced->shouldCloneFields() || !$this->supportsDirectFields($advanced)
                ) {
                    continue;
                }
                $paths[$advanced->getPath()] = true;
                foreach ($advanced->getChildren() as $nested) {
                    if ($nested instanceof Group && isset(self::NESTED_EXPRESS_GROUPS[$nested->getId()])) {
                        $paths += $this->getExpressSubtree($nested);
                    }
                }
            }

            return $paths;
        }

        return [];
    }

    private function getExpressSubtree(Group $group): array
    {
        if ($group->getFrontendModel() || $group->shouldCloneFields() || !$this->supportsDirectFields($group)) {
            return [];
        }

        $paths = [$group->getPath() => true];
        foreach ($group->getChildren() as $child) {
            if ($child instanceof Group) {
                $paths += $this->getExpressSubtree($child);
            }
        }

        return $paths;
    }

    private function supportsDirectFields(Group $group, ?callable $allows = null): bool
    {
        $hasFields = false;
        foreach ($group->getChildren() as $element) {
            if (!$element instanceof Field) {
                continue;
            }
            $field = $element->getData();
            if (($allows && !$allows($field)) || !$this->renderers->resolve($field)) {
                return false;
            }
            $hasFields = true;
        }

        return $hasFields;
    }

    private function isNativeMethodGroup(mixed $group): bool
    {
        return $group instanceof Group
            && (in_array($group->getId(), self::OFFLINE_METHODS, true) || !empty($group->getData()['hyva_admin_native_group']))
            && $this->renderers->supportsChildren($group);
    }

    private function isMerchantGroup(mixed $group): bool
    {
        if (!$group instanceof Group || $group->getId() !== 'account' || $group->shouldCloneFields()
            || ltrim($group->getFrontendModel(), '\\') !== self::MERCHANT_FIELDSET
        ) {
            return false;
        }

        $merchant = false;
        foreach ($group->getChildren() as $field) {
            if (!$field instanceof Field || $field->getId() !== 'merchant_country'
                || $field->getConfigPath() !== 'paypal/general/merchant_country'
                || !$this->renderers->resolve($field->getData())
            ) {
                return false;
            }
            $merchant = true;
        }

        return $merchant;
    }

    private function addGroup(array &$paths, Group $group): void
    {
        $paths[$group->getPath()] = true;
        foreach ($group->getChildren() as $child) {
            if ($child instanceof Group) {
                $this->addGroup($paths, $child);
            }
        }
    }
}
