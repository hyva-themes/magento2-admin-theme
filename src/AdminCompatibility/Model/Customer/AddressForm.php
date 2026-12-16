<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Customer;

use Hyva\AdminCompatibility\Model\Form\OrderAddressFields;
use Magento\Backend\Model\UrlInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Controller\Adminhtml\Address\Save;
use Magento\Customer\Model\Address\DataProvider;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Form;
use Magento\Ui\Component\Form\Element\DataType\Media;
use Magento\Ui\Component\Form\Field;

class AddressForm
{
    private const CONFIG = [
        'dataScope', 'component', 'template', 'dataType', 'formElement', 'visible', 'required', 'label',
        '__disableTmpl', 'sortOrder', 'notice', 'default', 'size', 'attributeId', 'componentType',
        'validation', 'options', 'valueMap', 'prefer', 'filterBy', 'customEntry',
    ];
    private const VALIDATORS = ['required-entry', 'validate-alphanum', 'max_text_length', 'min_text_length'];
    private const CONTROLS = [
        'input' => ['text', 'form/element/abstract'],
        'select' => ['select', 'form/element/select'],
        'multiselect' => ['multiselect', 'form/element/multiselect'],
        'textarea' => ['textarea', 'form/element/textarea'],
        'checkbox' => ['checkbox', 'form/element/single-checkbox'],
        'multiline' => ['address_multiline', 'form/components/multiline'],
    ];

    public function __construct(
        private readonly UiComponentFactory $components,
        private readonly UrlInterface $urls,
        private readonly OrderAddressFields $regions,
        private readonly AddressAttachments $attachments
    ) {
    }

    public function prepare(CustomerInterface $customer, int $id, array $draft = []): ?array
    {
        $form = $this->components->create('customer_address_form');
        if (!$form instanceof Form || array_diff(array_keys($form->getChildComponents()), [
            'customer_address_form_data_source', 'messages', 'general',
        ])) {
            return null;
        }
        $provider = $form->getContext()->getDataProvider();
        $save = $this->urls->getUrl('customer/address/save');
        $validate = $this->urls->getUrl('customer/address/validate');
        $config = $provider->getConfigData();
        if (!$provider instanceof DataProvider || $provider->getPrimaryFieldName() !== 'entity_id'
            || $provider->getRequestFieldName() !== 'entity_id' || ($config['submit_url'] ?? null) !== $save
            || ($config['validate_url'] ?? null) !== $validate || ($config['aclResource'] ?? null) !== Save::ADMIN_RESOURCE
        ) {
            return null;
        }
        $source = $form->getDataSourceData()['data'] ?? [];
        if ((int) ($source['parent_id'] ?? 0) !== (int) $customer->getId()
            || (int) ($source['entity_id'] ?? 0) !== $id
        ) {
            return null;
        }
        $source['default_billing'] = $id && (int) $customer->getDefaultBilling() === $id ? '1' : '0';
        $source['default_shipping'] = $id && (int) $customer->getDefaultShipping() === $id ? '1' : '0';

        $draftValues = $draft['values'] ?? [];
        $fields = [];
        $countryMeta = [];
        $paths = [];
        foreach ($form->getComponent('general')?->getChildComponents() ?? [] as $key => $component) {
            if (!$component instanceof Field && !$component instanceof Media) {
                return null;
            }
            $component->prepare();
            $meta = (array) $component->getData('config');
            if (($meta['formElement'] ?? null) === AttachmentField::TYPE) {
                $value = $source[$key] ?? [];
                if (in_array($key, $draft['attachments'] ?? [], true)) {
                    $value = ['reselect' => true, 'existing' => $value];
                }
                $field = $this->attachment($key, $meta, $value);
                if ($field === null) {
                    return null;
                }
                $paths[$key] = $field['attachment']['file']['file'] ?? '';
                $fields[$key] = $field;
                continue;
            }
            if ($key === 'entity_id' && ($meta['formElement'] ?? null) === 'hidden') {
                continue;
            }
            if ($key === 'country_id') {
                $countryMeta = $this->countries((array) ($meta['options'] ?? []), (int) $customer->getWebsiteId());
                $meta['options'] = array_values($countryMeta);
                if (empty($source['country_id'])) {
                    foreach ($countryMeta as $code => $option) {
                        if (!empty($option['is_default'])) {
                            $source['country_id'] = $code;
                            break;
                        }
                    }
                }
            }
            $field = $this->field($key, $meta, $source[$key] ?? $meta['default'] ?? '');
            if ($field === null) {
                return null;
            }
            if ($field['type'] !== 'hidden' && isset($draftValues[$key])
                && $this->matchesOptions($field, $draftValues[$key])
            ) {
                $field = $this->field($key, $meta, $draftValues[$key]) ?? $field;
            }
            $fields[$key] = $field;
        }
        ksort($paths);
        if (array_keys($paths) !== $this->attachments->codes()
            || !isset(
                $fields['firstname'],
                $fields['lastname'],
                $fields['street'],
                $fields['country_id'],
                $fields['region_id'],
                $fields['postcode'],
                $fields['default_billing'],
                $fields['default_shipping']
            )) {
            return null;
        }

        $region = $fields['region_id'];
        $regionText = $draftValues['region'] ?? $source['region'] ?? '';
        $fields['region_id'] = $this->regions->region(
            $fields['country_id'],
            ['type' => 'address_region', 'id' => 'customer-address-region', 'name' => 'region',
                'value' => is_string($regionText) ? $regionText : '', 'options' => []] + $region,
            $region
        );
        $country = (string) $fields['country_id']['value'];
        $optional = array_keys(array_filter($countryMeta, static fn (array $option): bool => !empty($option['is_zipcode_optional'])));
        $hidden = array_keys(array_filter($countryMeta, static fn (array $option): bool => ($option['is_region_visible'] ?? true) === false));
        $fields['postcode']['required'] = !in_array($country, $optional, true);
        $fields['region_id']['region'] += [
            'postcodeId' => $fields['postcode']['id'],
            'optionalPostcodes' => $optional,
            'hiddenCountries' => $hidden,
            'visibleHere' => !in_array($country, $hidden, true),
        ];
        uasort($fields, static fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);

        return [
            'fields' => $fields, 'id' => $id, 'customerId' => (int) $customer->getId(),
            'save' => $draft ? $this->urls->getUrl('customer/address/save', $draft['query']) : $save,
            'validate' => $draft ? $this->urls->getUrl('customer/address/validate', $draft['query']) : $validate,
            'reset' => $draft['reset'] ?? '',
            'error' => $draft['error'] ?? '',
            // Values of a refused save: the form starts with unsaved changes.
            'draft' => !empty($draft['values']),
            'attachmentProof' => $paths ? $this->attachments->proof((int) $customer->getId(), $id, $paths) : '',
        ];
    }

    private function matchesOptions(array $field, mixed $value): bool
    {
        if ($field['name'] === 'region_id') {
            return is_string($value) && ($value === '' || ctype_digit($value));
        }
        if ($field['type'] === 'checkbox') {
            return is_string($value) && in_array($value, array_map('strval', $field['valueMap']), true);
        }
        if (!in_array($field['type'], ['select', 'multiselect'], true)) {
            return true;
        }

        $available = [];
        foreach (array_column($field['options'], 'value') as $option) {
            array_push($available, ...(is_array($option) ? array_column($option, 'value') : [$option]));
        }

        return !array_diff((array) $value, $available);
    }

    private function attachment(string $key, array $meta, mixed $value): ?array
    {
        if (!preg_match('/\A[a-z][a-z0-9_]*\z/i', $key) || ($meta['dataScope'] ?? null) !== $key
            || empty($meta['visible']) || !empty($meta['disabled']) || !empty($meta['required'])
            || !empty($meta['validation']['required-entry'])) {
            return null;
        }
        $url = $this->urls->getUrl(AttachmentField::ADDRESS_UPLOAD_ROUTE, ['_secure' => true]);
        $attachment = AttachmentField::prepare($meta, $value, $url, true);
        return $attachment === null ? null : [
            'type' => AttachmentField::TYPE, 'name' => $key, 'id' => 'customer-address-' . $key,
            'label' => (string) ($meta['label'] ?? ''), 'required' => false, 'sort' => (int) ($meta['sortOrder'] ?? 0),
            'attachment' => $attachment,
        ];
    }

    private function countries(array $options, int $website): array
    {
        $countries = [];
        foreach ($options as $option) {
            $value = $option['value'];
            if ($value === '' || !isset($option['website_ids'])
                || in_array($website, array_map('intval', $option['website_ids']), true)
            ) {
                $countries[$value] = $option;
            }
        }

        return $countries;
    }

    private function field(string $key, array $meta, mixed $value): ?array
    {
        $control = self::CONTROLS[$meta['formElement'] ?? ''] ?? null;
        $validation = (array) ($meta['validation'] ?? []);
        if (!$control || !preg_match('/\A[a-z][a-z0-9_]*\z/i', $key) || ($meta['dataScope'] ?? null) !== $key
            || array_diff(array_keys($meta), self::CONFIG) || array_diff(array_keys($validation), self::VALIDATORS)
            || (($meta['template'] ?? null) !== 'ui/form/field'
                && !(($control[0] ?? null) === 'address_multiline' && empty($meta['template'])))
        ) {
            return null;
        }
        [$type, $element] = $control;
        $component = match ($key) {
            'country_id' => 'Magento_Customer/js/form/element/country',
            'region_id' => 'Magento_Customer/js/form/element/region',
            'postcode' => 'Magento_Ui/js/form/element/post-code',
            default => 'Magento_Ui/js/' . $element,
        };
        if (($meta['component'] ?? null) !== $component
            || (isset($meta['filterBy']) && !in_array($key, ['country_id', 'region_id'], true))
            || ($meta['customEntry'] ?? ($key === 'region_id' ? null : '')) !== ($key === 'region_id' ? 'region' : '')
            || (!is_scalar($value) && (!in_array($type, ['address_multiline', 'multiselect'], true)
                || !is_array($value) || count(array_filter($value, 'is_scalar')) !== count($value)))
            || ($type === 'checkbox' && !isset($meta['valueMap']['true'], $meta['valueMap']['false']))
        ) {
            return null;
        }
        $visible = (bool) ($meta['visible'] ?? true);
        if (!$visible && !is_scalar($value)) {
            return null;
        }
        if ($type === 'address_multiline') {
            $size = (int) ($meta['size'] ?? 0);
            if ($size < 1 || $size > 8) {
                return null;
            }
            $lines = is_array($value) ? array_values($value) : explode("\n", (string) $value);
            if (count($lines) > $size && array_filter(array_slice($lines, $size))) {
                return null;
            }
        }

        return [
            'type' => $visible ? $type : 'hidden', 'name' => $key, 'id' => 'customer-address-' . $key,
            'label' => (string) ($meta['label'] ?? ''), 'scope' => $key, 'scopeLabel' => '',
            'notice' => (string) ($meta['notice'] ?? ''), 'value' => $value, 'options' => $meta['options'] ?? [],
            'required' => !empty($meta['required']) || !empty($validation['required-entry']),
            'disabled' => false, 'omitUntouched' => false, 'validation' => $validation,
            'sort' => (int) ($meta['sortOrder'] ?? 0),
        ] + ($type === 'checkbox' ? ['valueMap' => $meta['valueMap']] : [])
          + ($type === 'address_multiline' ? ['lines' => array_slice(array_pad($lines, $size, ''), 0, $size)] : []);
    }
}
