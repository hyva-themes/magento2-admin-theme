<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config;

use Magento\Config\Model\Config\Source\Yesno;
use Magento\Config\Model\Config\Structure\Element\AbstractComposite;
use Magento\Config\Model\Config\Structure\Element\Field;
use Magento\Config\Model\Config\Structure\Element\Group;
use Magento\Framework\Filesystem\Io\File;
use Magento\Framework\ObjectManagerInterface;
use Magento\Paypal\Block\Adminhtml\System\Config\Field\Depends\BmlSortOrder;
use Magento\Paypal\Block\Adminhtml\System\Config\Field\Depends\MerchantId;
use Magento\Paypal\Block\Adminhtml\System\Config\Field\Enable\Bml;
use Magento\Paypal\Block\Adminhtml\System\Config\Field\Enable\Express;
use Magento\Paypal\Block\Adminhtml\System\Config\Field\Enable\InContextApi;
use Magento\Paypal\Block\Adminhtml\System\Config\Field\Enable\Payment;
use Magento\Paypal\Block\Adminhtml\System\Config\Field\Hidden;
use Magento\Paypal\Block\Adminhtml\System\Config\Fieldset\Payment as Solution;
use Magento\Paypal\Model\Config\Rules\Reader;

class PaypalActivation
{
    private const EXPRESS = 'enable_express_checkout';
    private const HOSTED = 'pphs_enable';
    private const CONTEXT = 'enable_in_context_checkout';
    public const PAYFLOW = 'enable_paypal_payflow';
    public const VAULT = 'payflowpro_cc_vault_active';
    public const LINK_METHOD = 'payflow_link_ca';
    public const US_LINK_METHOD = 'payflow_link_us';
    public const LINK = 'enable_payflow_link';
    public const CANADIAN_EXPRESS = 'express_checkout_other';
    public const US_EXPRESS = 'express_checkout_us';
    public const STANDARD = 'wps_other';
    public const STANDARD_ACTIVE = 'payment/wps_express/active';
    private const CREDIT = 'enable_express_checkout_bml';
    public const PRO_CREDIT = 'enable_express_checkout_bml_payflow';
    public const ADVANCED_METHOD = 'payflow_advanced';
    public const ADVANCED = 'enable_payflow_advanced';
    private const CREDIT_SORT = 'express_checkout_bml_sort_order';
    public const US_BUNDLED_METHODS = [
        self::ADVANCED_METHOD => ['required_settings', self::ADVANCED, 'payment/payflow_advanced/active'],
        'paypal_payflowpro_with_express_checkout' => ['paypal_payflow_required', self::PAYFLOW, 'payment/payflowpro/active'],
        'wpp_usuk' => ['paypal_payflow_required', self::PAYFLOW, 'payment/paypal_payment_pro/active'],
    ];
    private const PAYFLOW_METHODS = [
        'paypal_payflowpro_au' => 'payment/payflowpro/active',
        'paypal_payflowpro_nz' => 'payment/payflowpro/active',
        'paypal_payflowpro_ca' => 'payment/payflowpro/active',
        'wpp_ca' => 'payment/paypal_payment_pro/active',
    ];
    private const FIELDS = [
        self::EXPRESS => ['express_checkout_required', 'payment/paypal_express/active', 'select', Payment::class],
        self::HOSTED => ['pphs_required_settings', 'payment/hosted_pro/active', 'select', Payment::class],
        self::CONTEXT => ['express_checkout_required', 'payment/paypal_express/in_context', 'select', InContextApi::class],
        'merchant_id' => ['express_checkout_required', 'payment/paypal_express/merchant_id', 'text', MerchantId::class],
    ];
    private const SELF_RULES = [
        'simpleMarkEnable', 'simpleDisable', 'conflict', 'paypalExpressMarkDisable',
        'paypalExpressLockConfigurationConditional', 'inContextEnable', 'inContextDisable',
        'inContextShowMerchantId', 'inContextHideMerchantId', 'inContextActivate', 'inContextDeactivate',
        'inContextDisableConditional', 'paypalBmlEnable', 'paypalBmlDisable', 'paypalBmlDisableConditional',
        'paypalShowSortOrder', 'paypalHideSortOrder', 'addCreditOption', 'removeCreditOption', 'removeCreditOptionConditional',
    ];

    public function __construct(
        private readonly File $fileIo,
        private readonly ObjectManagerInterface $objects,
        private readonly PaypalSwitch $switch
    ) {
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared config metadata check.
    public static function supports(array $field): bool
    {
        $path = $field['path'] ?? '';
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Read the existing Magento config path segment.
        $group = basename($path);
        // phpcs:ignore Magento2.Functions.DiscouragedFunction -- Read the parent segment of the logical config path.
        $method = basename(dirname($path));
        if ($method === self::STANDARD && $group === 'express_checkout_required') {
            return ($field['id'] ?? '') === self::EXPRESS
                && self::matchesField($field, [self::STANDARD_ACTIVE, Payment::class, 'select']);
        }
        $implicit = self::US_BUNDLED_METHODS[$method] ?? null;
        if ($implicit !== null && $group === $implicit[0]) {
            $credit = $method === self::ADVANCED_METHOD ? self::CREDIT : self::PRO_CREDIT;
            $expected = match ($field['id'] ?? '') {
                $implicit[1] => [$implicit[2], Payment::class, 'select'],
                $credit => ['payment/payflow_express_bml/active', Bml::class, 'select'],
                self::CREDIT_SORT => ['payment/payflow_express_bml/sort_order', BmlSortOrder::class, 'text'],
                self::VAULT => $method !== self::ADVANCED_METHOD ? ['payment/payflowpro_cc_vault/active', '', 'select'] : null,
                default => null,
            };
            return self::matchesField($field, $expected);
        }
        if (in_array($method, [self::LINK_METHOD, self::US_LINK_METHOD], true)
            && $group === PayflowCredentials::GROUPS['payflow_link'][0]
        ) {
            $expected = match ($field['id'] ?? '') {
                self::LINK => ['payment/payflow_link/active', Payment::class, 'select'],
                self::EXPRESS => ['payment/payflow_express/active', Express::class, 'select'],
                self::CREDIT => $method === self::US_LINK_METHOD ? ['payment/payflow_express_bml/active', Bml::class, 'select'] : null,
                self::CREDIT_SORT => $method === self::US_LINK_METHOD ? ['payment/payflow_express_bml/sort_order', BmlSortOrder::class, 'text'] : null,
                default => null,
            };
            return self::matchesField($field, $expected);
        }
        if (in_array($field['id'] ?? '', [self::PAYFLOW, self::VAULT], true)) {
            return self::supportsPayflowField($field, $method, $group);
        }
        $expected = self::FIELDS[$field['id'] ?? ''] ?? null;
        return $expected !== null && $group === $expected[0]
            && ($field['config_path'] ?? '') === $expected[1] && ($field['type'] ?? null) === $expected[2]
            && ltrim($field['frontend_model'] ?? '', '\\') === $expected[3] && empty($field['backend_model'])
            && ($expected[2] !== 'select' || ltrim($field['source_model'] ?? '', '\\') === Yesno::class);
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Part of the static metadata check.
    private static function matchesField(array $field, ?array $expected): bool
    {
        return $expected !== null && ($field['config_path'] ?? '') === $expected[0] && ($field['type'] ?? '') === $expected[2]
            && ltrim($field['frontend_model'] ?? '', '\\') === $expected[1] && empty($field['backend_model'])
            && ($expected[2] !== 'select' || ltrim($field['source_model'] ?? '', '\\') === Yesno::class);
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Part of the static metadata check.
    private static function supportsPayflowField(array $field, string $method, string $group): bool
    {
        $primary = $field['id'] === self::PAYFLOW;
        $activePath = self::PAYFLOW_METHODS[$method] ?? null;
        return $activePath !== null && $group === PayflowCredentials::GROUPS['payflowpro'][0]
            && ($field['type'] ?? '') === 'select'
            && ($field['config_path'] ?? '') === ($primary ? $activePath : 'payment/payflowpro_cc_vault/active')
            && ltrim($field['frontend_model'] ?? '', '\\') === ($primary ? Payment::class : '')
            && ltrim($field['source_model'] ?? '', '\\') === Yesno::class && empty($field['backend_model']);
    }

    public function prepare(Group $setup, string $credentialsPath, array $active): ?array
    {
        $fields = [];
        $parent = $this->fileIo->getPathInfo($setup->getPath())['dirname'];
        $method = $this->fileIo->getPathInfo($parent)['basename'];
        $implicit = self::US_BUNDLED_METHODS[$method] ?? null;
        $payflow = isset(self::PAYFLOW_METHODS[$method]) || ($implicit !== null && $implicit[1] === self::PAYFLOW);
        $usLink = $method === self::US_LINK_METHOD;
        $link = $method === self::LINK_METHOD || $usLink;
        $creditId = $payflow && $implicit !== null ? self::PRO_CREDIT : self::CREDIT;
        $activationIds = match (true) {
            $method === self::STANDARD => [self::EXPRESS],
            $implicit !== null => [$implicit[1], $creditId, self::CREDIT_SORT, ...($payflow ? [self::VAULT] : [])],
            $link => [self::LINK, self::EXPRESS, ...($usLink ? [$creditId, self::CREDIT_SORT] : [])],
            $payflow => [self::PAYFLOW, self::VAULT],
            default => array_keys(self::FIELDS),
        };
        $implicitExpress = false;
        foreach ($setup->getChildren() as $field) {
            if (!$field instanceof Field) {
                continue;
            }
            $id = $field->getId();
            if ($method === self::STANDARD && in_array($id, [self::CONTEXT, 'merchant_id'], true)) {
                return null;
            }
            if ($implicit !== null && $id === self::EXPRESS) {
                $implicitExpress = self::matchesField($field->getData(), ['payment/payflow_express/active', Hidden::class, 'select'])
                    && !$field->getRequiredGroups()
                    && $field->getRequiredFields() === [$setup->getPath() . '/' . $implicit[1]];
            }
            if (in_array($id, [self::CREDIT, self::PRO_CREDIT], true) && !in_array($id, $activationIds, true)) {
                return null;
            }
            if (in_array($id, $activationIds, true)) {
                if (!self::supports($field->getData())) {
                    return null;
                }
                $fields[$id] = [
                    'path' => $field->getPath(),
                    'groups' => $field->getRequiredGroups(),
                    'fields' => $field->getRequiredFields(),
                ];
            }
        }

        $primaryId = match (true) {
            $implicit !== null => $implicit[1],
            $link => self::LINK,
            $payflow => self::PAYFLOW,
            isset($fields[self::HOSTED]) => self::HOSTED,
            default => self::EXPRESS,
        };
        $primary = $fields[$primaryId] ?? null;
        $context = $fields[self::CONTEXT] ?? null;
        $merchant = $fields['merchant_id'] ?? null;
        $vault = $fields[self::VAULT] ?? null;
        $bundled = $link ? ($fields[self::EXPRESS] ?? null) : null;
        $credit = $fields[$creditId] ?? null;
        $creditSort = $fields[self::CREDIT_SORT] ?? null;
        if ($primary === null || $primary['groups'] !== [$credentialsPath] || $primary['fields']
            || ($implicit !== null && !$implicitExpress)
            || ($context !== null && ($context['fields'] !== [$primary['path']] || $context['groups'] || $merchant === null))
            || ($context === null && $merchant !== null)
            || ($payflow && ($vault === null || $vault['fields'] || $vault['groups'] !== [$credentialsPath]))
            || ($link && ($bundled === null || $bundled['groups'] || $bundled['fields'] !== [$primary['path']]))
            || (($usLink || $implicit !== null) && ($credit === null || $credit['groups']
                || $credit['fields'] !== [$bundled['path'] ?? $primary['path']]
                || $creditSort === null || $creditSort['groups'] || $creditSort['fields']))
        ) {
            return null;
        }

        $switch = $this->prepareRules($method, $active);
        if ($switch === null) {
            return null;
        }

        return [
            'fields' => array_fill_keys(array_keys($fields), true),
            'controlField' => $primaryId,
            'standaloneRegion' => $usLink || $implicit !== null ? 'US' : ($link ? 'CA' : null),
            'control' => str_replace('/', '_', $primary['path']),
            'credentials' => str_replace('/', '_', $credentialsPath),
            'context' => $context === null ? null : str_replace('/', '_', $context['path']),
            'vault' => $vault === null ? null : str_replace('/', '_', $vault['path']),
            'bundled' => $bundled === null ? null : str_replace('/', '_', $bundled['path']),
            'credit' => $credit === null ? null : str_replace('/', '_', $credit['path']),
            'creditSort' => $creditSort === null ? null : str_replace('/', '_', $creditSort['path']),
            'switch' => $switch ?: null,
        ];
    }

    public function activeSolutions(AbstractComposite $parent, PreparedForm $form, array $ancestors = []): array
    {
        $active = [];
        foreach ($parent->getChildren() as $group) {
            if (!$group instanceof Group) {
                continue;
            }
            $groups = [...$ancestors, $group->getPath()];
            if (ltrim($group->getFrontendModel(), '\\') === Solution::class) {
                foreach ((array) $group->getAttribute('activity_path') as $path) {
                    if (is_string($path) && $form->getConfigValue($path)) {
                        $active[$group->getId()] = $groups;
                        break;
                    }
                }
            }
            $active += $this->activeSolutions($group, $form, $groups);
        }
        return $active;
    }

    private function prepareRules(string $method, array $active): ?array
    {
        if (!class_exists(Reader::class)) {
            return null;
        }
        $rules = $this->objects->create(Reader::class)->read();
        $solution = $rules[$method] ?? [];
        $events = $solution['events']["[data-enable='payment']"] ?? [];
        $enable = $events['activate-rule'] ?? [];
        $predicate = $enable['predicate'] ?? [];
        if (($enable['value'] ?? null) !== '1' || ($events['deactivate-rule']['value'] ?? null) !== '0'
            || ($predicate && (($predicate['name'] ?? null) !== 'confirm' || ($predicate['event'] ?? null) !== 'deactivate-rule'))
        ) {
            return null;
        }
        $relations = $solution['relations'] ?? [];
        if ($method === self::STANDARD) {
            return !array_diff_key($active, [self::STANDARD => true]) && $this->hasSimpleStandardRules($solution)
                ? [] : null;
        }
        $usLink = $method === self::US_LINK_METHOD;
        $link = $method === self::LINK_METHOD || $usLink;
        $implicit = isset(self::US_BUNDLED_METHODS[$method]);
        $standalone = $usLink || $implicit ? self::US_EXPRESS : self::CANADIAN_EXPRESS;
        $bundled = $link || $implicit;
        if ($implicit) {
            if (!$this->hasImplicitRules($method, $solution, $rules[self::US_EXPRESS] ?? [])) {
                return null;
            }
        } else {
            $selfRules = isset(self::PAYFLOW_METHODS[$method]) || $link
                ? ['simpleMarkEnable', 'simpleDisable', 'conflict'] : self::SELF_RULES;
            if ($link) {
                $linkRules = $this->linkRules($solution, $rules[$standalone] ?? [], $standalone, $usLink);
                if ($linkRules === null) {
                    return null;
                }
                $selfRules = [...$selfRules, ...$linkRules];
            }
            foreach ($relations as $target => $types) {
                if ($link && $target === $standalone) {
                    continue;
                }
                if (array_diff(array_keys($types), $target === ':self' ? $selfRules : ['disable'])) {
                    return null;
                }
            }
        }
        $conflicts = ($predicate['argument'] ?? []) + array_fill_keys(array_keys($relations), null);
        unset($conflicts[':self']);
        foreach ($relations[':self']['conflict'] ?? [] as $rule) {
            $conflicts += $rule['argument'] ?? [];
        }
        $competing = array_intersect_key($active, $conflicts);
        if ($bundled && !isset($active[$method])) {
            unset($competing[$standalone]);
        }
        if (!$competing) {
            return [];
        }
        if (count($competing) !== 1 || isset($active[$method]) || !empty($enable['include'])) {
            return null;
        }

        $source = array_key_first($competing);
        $usTransition = ($usLink || $implicit) && $this->canReplaceUsBundle($source, $rules);

        return $this->switch->getAction($method, reset($competing), $rules, $enable, $usTransition);
    }

    private function hasSimpleStandardRules(array $solution): bool
    {
        $selector = "[data-enable='payment']";
        $events = $solution['events'][$selector] ?? [];
        $predicate = $events['activate-rule']['predicate'] ?? [];
        $conflicts = array_keys($predicate['argument'] ?? []);
        if (count($solution['events'] ?? []) !== 1 || count($events) !== 2 || !$conflicts || empty($predicate['message'])
            || !empty($events['activate-rule']['include'])
            || ($events['deactivate-rule'] ?? null) !== ['value' => '0', 'include' => '', 'predicate' => []]
            || ($predicate['argument'] ?? []) !== array_combine($conflicts, $conflicts)
        ) {
            return false;
        }

        $expected = array_fill_keys($conflicts, ['disable' => [$this->rule('activate-rule')]]);
        $expected[':self'] = [
            'simpleMarkEnable' => [$this->rule('activate-rule')],
            'simpleDisable' => [$this->rule('deactivate-rule')],
            'conflict' => [$this->rule(':load', $conflicts)],
        ];
        return ($solution['relations'] ?? []) == $expected;
    }

    private function canReplaceUsBundle(string $source, array $rules): bool
    {
        $solution = $rules[$source] ?? [];
        $standalone = $rules[self::US_EXPRESS] ?? [];
        if ($source !== self::US_LINK_METHOD) {
            return isset(self::US_BUNDLED_METHODS[$source]) && $this->hasImplicitRules($source, $solution, $standalone);
        }
        $selfRules = $this->linkRules($solution, $standalone, self::US_EXPRESS, true);
        return $selfRules !== null
            && !array_diff(array_keys($solution['relations'][':self'] ?? []), ['simpleMarkEnable', 'simpleDisable', 'conflict', ...$selfRules])
            && ($solution['relations'][':self']['simpleDisable'] ?? null) === [$this->rule('deactivate-rule')];
    }

    private function hasImplicitRules(string $method, array $solution, array $express): bool
    {
        $events = $solution['events'] ?? [];
        $credit = $events["[data-enable='bml']"] ?? [];
        if (($credit['activate-bml'] ?? null) !== ['value' => '1', 'include' => '', 'predicate' => []]
            || ($credit['deactivate-bml'] ?? null) !== ['value' => '0', 'include' => '', 'predicate' => []]
            || count($credit) !== 2 || !$this->hasStandaloneDeactivation($express, true)
        ) {
            return false;
        }

        $relations = $solution['relations'] ?? [];
        $alternatives = array_diff([...array_keys(self::US_BUNDLED_METHODS), self::US_LINK_METHOD], [$method]);
        $conflicts = [...$alternatives, 'wps_express', self::US_EXPRESS];
        $link = [
            'disable' => [$this->rule('activate-rule')],
            'payflowExpressDisableConditional' => [$this->rule('deactivate-rule', $alternatives)],
            'payflowBmlDisableConditional' => [$this->rule('deactivate-rule', $alternatives), $this->rule('deactivate-bml')],
            'payflowBmlEnableConditional' => [$this->rule('activate-bml', [$method])],
        ];
        if ($method === 'wpp_usuk') {
            $usedefault = $events["tr:has(> td > [data-enable='payment']) [type='checkbox']"] ?? [];
            if ($usedefault !== [
                'usedefault-on' => ['value' => '1', 'include' => '', 'predicate' => []],
                'usedefault-off' => ['value' => '0', 'include' => '', 'predicate' => []],
            ]) {
                return false;
            }
            $link['payflowExpressUsedefaultDisable'] = [$this->rule('usedefault-off')];
            $link['payflowExpressUsedefaultEnable'] = [$this->rule('usedefault-on')];
        }
        $expected = array_fill_keys([...$alternatives, 'wps_express'], ['disable' => [$this->rule('activate-rule')]]);
        $expected[self::US_LINK_METHOD] = $link;
        $expected[self::US_EXPRESS] = [
            'paypalExpressDisable' => [$this->rule('activate-rule')],
            'simpleMarkEnable' => [$this->rule('activate-rule')],
            'paypalExpressLockConfiguration' => [$this->rule('activate-rule')],
            'paypalExpressMarkDisable' => [$this->rule('deactivate-rule', $alternatives)],
            'paypalExpressUnlockConfiguration' => [$this->rule('deactivate-rule', $alternatives)],
        ];
        $expected[':self'] = [
            'simpleMarkEnable' => [$this->rule('activate-rule')],
            'payflowBmlEnable' => [$this->rule('activate-rule')],
            'payflowShowSortOrder' => [$this->rule('activate-rule')],
            'simpleDisable' => [$this->rule('deactivate-rule')],
            'payflowBmlDisable' => [$this->rule('deactivate-rule')],
            'payflowHideSortOrder' => [$this->rule('deactivate-rule')],
            'payflowExpressDisableConditional' => [$this->rule(':load')],
            'payflowBmlDisableConditional' => [$this->rule(':load')],
            'conflict' => [$this->rule(':load', $conflicts)],
        ];
        return $relations == $expected;
    }

    private function rule(string $event, array $arguments = []): array
    {
        return ['event' => $event, 'argument' => $arguments ? array_combine($arguments, $arguments) : []];
    }

    private function linkRules(array $solution, array $express, string $standalone, bool $us): ?array
    {
        if ($us) {
            $events = $solution['events']["[data-enable='express']"] ?? [];
            if (($events['activate-express']['value'] ?? null) !== '1'
                || ($events['deactivate-express']['value'] ?? null) !== '0'
                || count($events) !== 2
            ) {
                return null;
            }
        }
        $relations = $solution['relations'] ?? [];
        $target = $relations[$standalone] ?? [];
        $requiredEffects = [
            'simpleMarkEnable' => 'activate-rule',
            'paypalExpressDisable' => 'activate-rule',
            'paypalExpressLockConfiguration' => 'activate-rule',
            'paypalExpressMarkDisable' => 'deactivate-rule',
            'paypalExpressUnlockConfiguration' => 'deactivate-rule',
        ];
        foreach ($requiredEffects as $type => $event) {
            if (array_column($target[$type] ?? [], 'event') !== [$event]) {
                return null;
            }
        }
        if (array_diff_key($target, $requiredEffects)) {
            return null;
        }
        $actions = $us ? [
            'payflowExpressEnable' => ['activate-rule'],
            'payflowExpressLockConditional' => [':load'],
            'payflowExpressEnableConditional' => ['deactivate-rule'],
            'payflowBmlEnable' => ['activate-rule', 'activate-express'],
            'payflowBmlEnableConditional' => ['deactivate-rule'],
            'payflowBmlDisableConditionalExpress' => ['deactivate-express', ':load'],
            'payflowBmlLockConditional' => [':load'],
            'payflowShowSortOrder' => ['activate-rule', 'activate-express'],
            'payflowHideSortOrder' => ['deactivate-rule', 'deactivate-express'],
        ] : [
            'payflowExpressEnable' => ['activate-rule'],
            'payflowExpressDisable' => ['deactivate-rule'],
            'payflowExpressLockConditional' => [':load'],
        ];
        foreach ($actions as $type => $events) {
            if (array_column($relations[':self'][$type] ?? [], 'event') !== $events) {
                return null;
            }
        }
        return $this->hasStandaloneDeactivation($express, $us) ? array_keys($actions) : null;
    }

    private function hasStandaloneDeactivation(array $express, bool $us): bool
    {
        $disableEvent = $express['events']["[data-enable='payment']"]['deactivate-rule'] ?? [];
        $effects = [];
        foreach ($express['relations'] ?? [] as $target => $rules) {
            foreach ($rules as $type => $events) {
                if (in_array('deactivate-rule', array_column($events, 'event'), true)) {
                    if ($target !== ':self') {
                        return false;
                    }
                    $effects[] = $type;
                }
            }
        }
        sort($effects);
        $expected = $us
            ? ['inContextDisable', 'inContextHideMerchantId', 'paypalBmlDisable', 'paypalExpressMarkDisable',
                'paypalHideSortOrder', 'simpleDisable']
            : ['inContextDisable', 'inContextHideMerchantId', 'paypalExpressMarkDisable', 'simpleDisable'];
        return ($disableEvent['value'] ?? null) === '0' && empty($disableEvent['predicate']) && empty($disableEvent['include'])
            && $effects === $expected;
    }
}
