<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Customer;

use Hyva\AdminCompatibility\Model\Form\FieldExtensions;
use Hyva\AdminCompatibility\Model\Form\ProviderRemainder;
use Hyva\AdminCompatibility\Model\Form\SelectInitialValue;
use Hyva\AdminCompatibility\Model\Form\SingleCheckboxValue;
use Hyva\AdminCompatibility\Ui\PickerConfig;
use Magento\Customer\Api\CustomerMetadataInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Phrase;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Container;
use Magento\Ui\Component\Form\Element\DataType\Media;
use Magento\Ui\Component\Form\Field;

class FormFields
{
    private const ELEMENTS = [
        'input' => 'abstract', 'email' => 'abstract', 'select' => 'select',
        'textarea' => 'textarea', 'checkbox' => 'single-checkbox', 'date' => 'date', 'multiselect' => 'multiselect',
    ];
    private const VALIDATION = [
        'required-entry', 'required-entry-website', 'validate-email', 'validate-date',
        'validate-dob', 'max_text_length', 'no-marginal-whitespace',
    ];
    private const PRESERVED = [
        'entity_id', 'website_id', 'store_id', 'created_in', 'sendemail_store_id', 'confirmation',
        'default_billing', 'default_shipping', 'password_hash', 'rp_token', 'rp_token_created_at',
        'created_at', 'updated_at', 'failures_num', 'first_failure', 'lock_expires',
    ];
    private const ASSISTANCE = 'extension_attributes.assistance_allowed';

    /** Customer form data Magento posts in its own way, or the editor posts through its fields. */
    private const MAGENTO_DATA = [
        'customer', 'customer_id', 'address', 'default_billing_address', 'default_shipping_address',
    ];

    private const MAGENTO_CUSTOMER_DATA = [
        'entity_id', 'id', 'extension_attributes', 'custom_attributes', 'sendemail_store_id', 'addresses',
        'default_billing', 'default_shipping', 'confirmation', 'rp_token', 'rp_token_created_at', 'failures_num',
        'first_failure', 'lock_expires', 'created_at', 'updated_at', 'created_in', 'disable_auto_group_change',
        'website_id', 'store_id', 'group_id',
    ];

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly TimezoneInterface $timezone,
        private readonly CreateScope $createScope,
        private readonly FormDraft $drafts,
        private readonly CustomerMetadataInterface $metadata,
        private readonly FieldExtensions $extensions,
        private readonly ProviderRemainder $providerRemainder
    ) {
    }

    /**
     * What a module adds to the customer form data without a field: Magento's form posts it with every save.
     *
     * The customer's attributes and Magento's own entries are left out: the account form posts the attributes it shows
     * and Magento keeps the others, and addresses have their own editor.
     *
     * @param array $source The customer form data: customer, addresses and a module's own entries.
     * @param array $form The prepared account form.
     * @return array<string,string>|null Request name => value, or null when a value cannot be posted.
     */
    public function providerValues(array $source, array $form): ?array
    {
        $customer = (array) ($source['customer'] ?? []);
        foreach ($this->metadata->getAllAttributesMetadata() as $attribute) {
            unset($customer[$attribute->getAttributeCode()]);
        }
        $posted = $form['hidden'] ?? [];
        foreach (array_keys($form['fields'] ?? []) as $code) {
            $posted['customer[' . strtok((string) $code, '.') . ']'] = true;
        }

        return $this->providerRemainder->inputs(
            ['customer' => array_diff_key($customer, array_flip(self::MAGENTO_CUSTOMER_DATA))]
                + array_diff_key($source, array_flip(self::MAGENTO_DATA)),
            $posted,
            ['customer']
        );
    }

    public function prepare(
        UiComponentInterface $account,
        array $customer,
        bool $creating,
        array $draft = [],
        bool $allowWebsiteChange = false,
        mixed $scopeProof = null,
        string $uploadUrl = ''
    ): ?array {
        $configs = $this->fieldConfigs($account);
        if ($configs === null) {
            return null;
        }
        $form = $this->values($configs, $customer, $creating, $allowWebsiteChange, $uploadUrl);
        $codes = AttachmentField::codes($this->metadata);
        if ($form !== null && ($form['hidden'][FormDraft::ATTACHMENTS] ?? '') !== implode(',', $codes)) {
            return null;
        }
        if ($form === null || !$draft) {
            return $form;
        }

        if (!$creating && ($scopeProof !== null || (isset($draft['website_id'])
                && (string) $draft['website_id'] !== (string) $customer['website_id']))
            && (!is_string($scopeProof)
                || !hash_equals($form['hidden'][FormDraft::SCOPE_PROOF] ?? '', $scopeProof))
        ) {
            return null;
        }
        $customer = $this->drafts->overlay($customer, $form, $draft);
        $restored = $customer === null ? null : $this->values($configs, $customer, $creating, $allowWebsiteChange, $uploadUrl);
        return $restored === null ? null : [
            'omitUntouched' => $form['omitUntouched'],
            'website' => $form['website'],
            'hidden' => $form['hidden'],
        ] + $restored;
    }

    private function values(
        array $configs,
        array $customer,
        bool $creating,
        bool $allowWebsiteChange,
        string $uploadUrl
    ): ?array {
        $storedView = isset($customer['store_id']) ? (int) $customer['store_id'] : null;
        $unassigned = !$creating && !$storedView;
        $scope = $creating || $allowWebsiteChange ? $this->createScope->prepare($configs) : null;
        $websiteEditable = $creating || count($scope ?? []) > 1;
        if (!$creating && ((!$websiteEditable && !$unassigned) || $this->inactive($configs['website_id'] ?? [])
                || $this->inactive($configs['sendemail_store_id'] ?? []))
        ) {
            $scope = null;
        }
        $websiteEditable = $scope !== null && $websiteEditable;
        if ($creating && $scope === null) {
            return null;
        }

        if ($scope !== null) {
            $website = (int) ($customer['website_id'] ?? array_key_first($scope));
            $defaults = $scope[$website] ?? null;
            if ($defaults === null) {
                return null;
            }
            $options = $defaults['options'];
            $selection = $creating ? $defaults['store'] : ($storedView ?? $defaults['firstStore']);
            if (!$creating && $storedView === 0) {
                $selection = '';
                $configs['sendemail_store_id']['required'] = true;
                array_unshift($options, ['value' => '', 'label' => __('Choose a Store View')]);
            }
            $customer += [
                'website_id' => $website,
                'group_id' => $defaults['group'],
                'sendemail_store_id' => $selection,
            ];
            $configs['website_id']['component'] = 'Magento_Ui/js/form/element/select';
            $configs['sendemail_store_id']['options'] = $options;
            unset(
                $configs['website_id']['imports'],
                $configs['sendemail_store_id']['imports'],
                $configs['sendemail_store_id']['filterBy']
            );
            $configs = ['website_id' => $configs['website_id']] + $configs;
        }

        $website = (int) $customer['website_id'];
        $websiteLabel = '';
        $fields = [];
        $omit = [];
        $dates = [];
        $requiredWebsites = [];
        $attachments = [];
        $inputCount = 8;
        $preserved = array_diff(
            self::PRESERVED,
            $websiteEditable ? ['website_id', 'sendemail_store_id'] : ($scope !== null ? ['sendemail_store_id'] : [])
        );
        foreach ($configs as $name => $config) {
            if ($name === 'website_id') {
                $websiteLabel = $this->optionLabel($config['options'] ?? [], (string) $website) ?? '';
            }
            $showDisabled = !empty($config['disabled']) && empty($config['componentDisabled'])
                && ($config['visible'] ?? true) && in_array($config['formElement'] ?? '', ['input', 'text', 'textarea'], true);
            if (in_array($name, $preserved, true) || (!$showDisabled && $this->inactive($config))) {
                if (($config['formElement'] ?? null) === AttachmentField::TYPE && !empty($customer[$name])) {
                    return null;
                }
                if (($config['dataType'] ?? '') === 'boolean' && !in_array($name, $preserved, true)
                    && $name !== self::ASSISTANCE && !SingleCheckboxValue::isFalse($customer[$name] ?? null)
                ) {
                    return null;
                }
                continue;
            }
            if ($name === self::ASSISTANCE
                && !$this->authorization->isAllowed('Magento_LoginAsCustomer::allow_shopping_assistance')
            ) {
                continue;
            }
            if ($name !== self::ASSISTANCE && !preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/D', $name)) {
                return null;
            }

            $value = $name === self::ASSISTANCE
                ? ($customer['extension_attributes']['assistance_allowed'] ?? null)
                : ($customer[$name] ?? null);
            if ($name === 'gender' && in_array($value, [0, '0'], true)
                && $this->optionLabel($config['options'] ?? [], '0') === null
            ) {
                // Magento stores an empty gender selection as zero.
                $value = null;
            }
            if ($creating && $name === self::ASSISTANCE) {
                $value ??= $config['valueMap']['false'] ?? null;
            }
            $isFile = ($config['formElement'] ?? null) === AttachmentField::TYPE;
            $translated = $isFile ? $this->attachment($config, $name, $value, $uploadUrl)
                : $this->field($config, $name, $value, $website);
            if ($translated === null) {
                return null;
            }

            if ($showDisabled) {
                $translated['disabled'] = true;
                $translated['preserveDisabled'] = true;
            }
            if ($isFile) {
                $attachments[$name] = $translated['attachment']['file']['file'] ?? '';
                $fields[$name] = $translated;
                $inputCount += 2;
                continue;
            }
            if ($translated['type'] === 'date') {
                $dates[] = $translated['name'];
            }
            if ($scope !== null && !empty($translated['validation']['required-entry-website'])) {
                $inputName = $translated['name'] . ($translated['type'] === 'multiselect' ? '[]' : '');
                $requiredWebsites[$inputName] = array_map('strval', $translated['validation']['required-entry-website']);
            }
            if (!$creating && $value === null && $translated['type'] !== 'checkbox'
                && ($translated['type'] !== 'multiselect' || $translated['value'] === [])
            ) {
                $omit[$translated['name']] = '';
            }
            if (!$creating && $name === 'sendemail_store_id' && !$unassigned) {
                $omit[$translated['name']] = (string) $storedView;
            }
            if (!$creating && $name === self::ASSISTANCE) {
                $omit[$translated['name']] = (string) $translated['value'];
            }
            $fields[$name] = $translated;
            $inputCount += $translated['type'] === 'multiselect'
                ? 1 + array_sum(array_map('count', PickerConfig::optionGroups($translated['options']))) : 2;
        }

        $limit = (int) ini_get('max_input_vars');
        if ($websiteLabel === '' || !isset($fields['firstname'], $fields['lastname'], $fields['email'], $fields['group_id'])
            || ($scope !== null && !isset($fields['sendemail_store_id'])) || ($websiteEditable && !isset($fields['website_id']))
            || ($limit > 0 && $inputCount > $limit)
        ) {
            return null;
        }

        $hidden = $creating ? [] : [
            'customer[entity_id]' => $customer['entity_id'],
            'customer_id' => $customer['entity_id'],
        ];
        if (!$creating) {
            if ($storedView !== null) {
                $hidden['customer[store_id]'] = $storedView;
            }
            if (!$websiteEditable) {
                $hidden['customer[website_id]'] = $customer['website_id'];
            }
            if ($scope !== null) {
                $hidden[FormDraft::SCOPE_PROOF] = $this->drafts->scopeProof((int) $customer['entity_id'], $website, $storedView);
            }
        }
        if ($attachments) {
            ksort($attachments);
            $hidden[FormDraft::ATTACHMENTS] = implode(',', array_keys($attachments));
            $hidden[FormDraft::ATTACHMENT_PROOF] = $this->drafts->attachmentProof(
                (int) ($customer['entity_id'] ?? 0),
                $attachments
            );
        }

        return [
            'fields' => $fields,
            'website' => $websiteLabel,
            'dates' => $dates,
            'omitUntouched' => $omit,
            'scope' => $scope,
            'requiredWebsites' => $requiredWebsites,
            'hidden' => $hidden,
        ];
    }

    private function fieldConfigs(UiComponentInterface $account): ?array
    {
        $components = $this->components($account);
        if ($components === null) {
            return null;
        }
        $configs = [];
        foreach ($components as $field) {
            $field->prepare();
            $config = $this->extensions->configuration($field);
            $name = $config['dataScope'] ?? $field->getName();
            if (!is_string($name) || isset($configs[$name])) {
                return null;
            }
            $configs[$name] = $config;
        }
        return $configs;
    }

    private function components(UiComponentInterface $parent): ?array
    {
        $children = $parent->getChildComponents();
        uasort($children, static fn (UiComponentInterface $a, UiComponentInterface $b): int =>
            (int) $a->getData('config/sortOrder') <=> (int) $b->getData('config/sortOrder'));
        $fields = [];
        foreach ($children as $component) {
            if ($component instanceof Field || $component instanceof Media) {
                $fields[] = $component;
                continue;
            }
            if (!$component instanceof Container
                || $component->getData('config/component') !== 'Magento_Ui/js/form/components/group'
                || $component->getData('config/dataScope') !== false
                || ($nested = $this->components($component)) === null
            ) {
                return null;
            }
            array_push($fields, ...$nested);
        }

        return $fields;
    }

    private function attachment(array $config, string $name, mixed $value, string $uploadUrl): ?array
    {
        $attachment = AttachmentField::prepare($config, $value, $uploadUrl);
        $label = $config['label'] ?? null;
        if ($attachment === null || (!is_string($label) && !$label instanceof Phrase)) {
            return null;
        }

        return [
            'id' => 'hyva-admin-customer-' . $name,
            'name' => 'customer[' . $name . ']',
            'label' => (string) $label,
            'type' => AttachmentField::TYPE,
            'required' => !empty($config['required']) || !empty($config['validation']['required-entry']),
            'attachment' => $attachment,
        ];
    }

    private function field(array $config, string $name, mixed $value, int $website): ?array
    {
        $config = $this->extensions->prepareField($config);
        if ($config === null) {
            return null;
        }
        $element = $config['formElement'] ?? '';
        $rules = $config['validation'] ?? [];
        if (!is_string($element) || !isset(self::ELEMENTS[$element]) || !is_array($rules)) {
            return null;
        }
        $component = $config['component'] ?? '';
        $standard = $component === 'Magento_Ui/js/form/element/' . self::ELEMENTS[$element];
        $template = $config['nativePresentation']['nativeTemplate'] ?? (!$standard && is_string($component)
            ? $this->extensions->template($component, $config) : null);
        $constraints = $this->extensions->validation($element, $rules, self::VALIDATION);
        if ((!$standard && $template === null) || $constraints === null
            || ($config['template'] ?? 'ui/form/field') !== 'ui/form/field'
            || ($template === null && !in_array($config['elementTmpl'] ?? '', ['', 'ui/form/element/' . $element], true))
            || ($value !== null && !is_scalar($value) && ($element !== 'multiselect' || !is_array($value)))
        ) {
            return null;
        }
        foreach (['imports', 'exports', 'listens', 'links', 'switcherConfig', 'filterBy', 'service', 'deps'] as $behavior) {
            if (!empty($config[$behavior])) {
                return null;
            }
        }

        $options = $config['options'] ?? [];
        $map = $config['valueMap'] ?? [];
        $value ??= $element === 'checkbox' ? SingleCheckboxValue::fallback($config)
            : ($config['value'] ?? $config['default'] ?? '');
        $checkbox = $element === 'checkbox' ? SingleCheckboxValue::resolve($map, $value) : null;
        if ($element === 'multiselect') {
            $selection = $this->multiselect($options, $value);
            if ($selection === null) {
                return null;
            }
            [$options, $value] = $selection;
        } elseif (is_scalar($value)) {
            // Magento's select without a caption shows its first option for a missing value, and the form posts it.
            $value = (string) ($element === 'select' ? SelectInitialValue::resolve($value, $config, $options) : $value);
        } else {
            return null;
        }
        $websiteRules = $rules['required-entry-website'] ?? [];
        if (!is_array($websiteRules)) {
            return null;
        }
        $required = $websiteRules ? in_array((string) $website, array_map('strval', $websiteRules), true)
            : !empty($config['required']) || !empty($rules['required-entry']);
        if ($element === 'select' && $this->optionLabel($options, $value) === null) {
            if ($value !== '' || $required) {
                return null;
            }
            $options = [['value' => '', 'label' => $config['caption'] ?? __('Please select')], ...$options];
        }
        if ($element === 'checkbox' && $checkbox === null) {
            return null;
        }
        if ($element === 'date' && (!$this->supportsDate($options, $value)
            || (!empty($rules['validate-dob']) && $name !== 'dob'))
        ) {
            return null;
        }

        $label = $config['description'] ?? $config['label'] ?? $name;
        $notice = $config['notice'] ?? '';
        if ((!is_string($label) && !$label instanceof Phrase) || (!is_string($notice) && !$notice instanceof Phrase)) {
            return null;
        }
        return [
            'id' => 'hyva-admin-customer-' . str_replace('.', '-', $name),
            'name' => 'customer[' . str_replace('.', '][', $name) . ']',
            'scope' => $name,
            'scopeLabel' => '',
            'label' => (string) $label,
            'notice' => (string) $notice,
            'type' => $element,
            'value' => $value,
            'required' => $required,
            'disabled' => false,
            'validation' => $rules,
            'omitUntouched' => false,
            'options' => $options,
            'valueMap' => $map,
            'pristineValue' => $checkbox['pristine'] ?? null,
            'dateMax' => $element === 'date' && ($options['maxDate'] ?? '') === '-1d'
                ? $this->timezone->date()->modify('-1 day')->format('Y-m-d')
                : '',
        ] + ($config['nativePresentation'] ?? []) + $constraints + ($template === null ? [] : ['nativeTemplate' => $template]);
    }

    private function optionLabel(array $options, string $value): ?string
    {
        foreach (PickerConfig::optionGroups($options) as $group) {
            foreach ($group as $option) {
                if (!empty($option['disabled']) || !is_scalar($option['value'] ?? null)
                    || (!is_string($option['label'] ?? null) && !($option['label'] ?? null) instanceof Phrase)
                ) {
                    continue;
                }
                if ((string) $option['value'] === $value) {
                    return (string) $option['label'];
                }
            }
        }

        return null;
    }

    private function multiselect(array $options, mixed $value): ?array
    {
        if (!is_scalar($value) && (!is_array($value) || !array_is_list($value))) {
            return null;
        }
        $choices = $available = [];
        foreach (PickerConfig::optionGroups($options) as $heading => $group) {
            $entries = [];
            foreach ($group as $option) {
                $label = $option['label'] ?? null;
                if (!is_scalar($option['value'] ?? null) || (!is_string($label) && !$label instanceof Phrase)) {
                    return null;
                }
                $id = (string) $option['value'];
                if ($id === '') {
                    continue;
                }
                if (str_contains($id, ',')) {
                    return null;
                }
                $entries[] = $option;
                if (!$option['disabled']) {
                    $available[$id] = true;
                }
            }
            if (!$entries) {
                continue;
            }
            if ($heading === '') {
                foreach ($entries as $entry) {
                    $choices[] = $entry;
                }
            } else {
                $choices[] = ['label' => $heading, 'value' => $entries];
            }
        }

        $selected = [];
        foreach (is_array($value) ? $value : explode(',', (string) $value) as $id) {
            if (!is_scalar($id) || ((string) $id !== '' && !isset($available[(string) $id]))) {
                return null;
            }
            if ((string) $id !== '') {
                $selected[(string) $id] = (string) $id;
            }
        }

        return [$choices, array_values($selected)];
    }

    private function supportsDate(array $options, string $value): bool
    {
        if (!empty($options['showsTime']) || !empty($options['timeOnly'])
            || !empty($options['minDate']) || !in_array($options['maxDate'] ?? '', ['', '-1d'], true)
        ) {
            return false;
        }

        return $value === '' || (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)
            && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4)));
    }

    private function inactive(array $config): bool
    {
        return !empty($config['disabled']) || !empty($config['componentDisabled'])
            || (isset($config['visible']) && !$config['visible']);
    }
}
