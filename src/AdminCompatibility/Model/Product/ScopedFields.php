<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Hyva\AdminCompatibility\Model\Product\Translator\FixedProductTax;
use Magento\Bundle\Model\Product\Type as BundleType;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Attribute\Backend\DefaultBackend;
use Magento\Catalog\Model\Attribute\ScopeOverriddenValue;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Backend\Boolean;
use Magento\Catalog\Model\Product\Attribute\Backend\Price;
use Magento\Catalog\Model\Product\Attribute\Backend\Url;
use Magento\Eav\Model\Entity\Attribute\Backend\ArrayBackend;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Container;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;

class ScopedFields
{
    private const ELEMENTS = ['input', 'textarea', 'select', 'multiselect', 'checkbox', 'wysiwyg'];
    private const BACKENDS = ['', DefaultBackend::class, ArrayBackend::class, Price::class, Boolean::class];

    public function __construct(
        private readonly PreservedData $preservedData,
        private readonly ScopeOverriddenValue $overridden,
        private readonly FormFields $translator,
        private readonly array $scopedBackends = []
    ) {
    }

    public function groups(UiComponentInterface $form, array $record, Product $product, array $source = []): ?array
    {
        $groups = [];
        $attributes = $product->getAttributes();
        foreach ($form->getChildComponents() as $group) {
            $config = (array) $group->getData('config');
            if ($group->getName() === 'alerts' && ($config['visible'] ?? true) && empty($config['componentDisabled'])) {
                $section = $this->translator->alerts($group, $product);
                if ($section === null) {
                    return null;
                }
                if (isset($section['template'])) {
                    $groups[] = $section + [
                        'id' => $group->getName(),
                        'label' => (string) ($config['label'] ?? __('Product Alerts')),
                        'sortOrder' => (int) ($config['sortOrder'] ?? 0),
                        'fields' => [],
                    ];
                }
                continue;
            }
            if (!$group instanceof Fieldset || !in_array($config['dataScope'] ?? '', ['data', 'data.product'], true)
                || !($config['visible'] ?? true) || !empty($config['componentDisabled'])
            ) {
                continue;
            }

            $fields = $config['dataScope'] === 'data'
                ? $this->translator->rootFields($group, $source, $product)
                : $this->fields($group, $record, $product, $attributes);
            if ($fields === null) {
                return null;
            }
            if ($fields) {
                $groups[] = [
                    'id' => $group->getName(),
                    'label' => (string) ($config['label'] ?? __('Product Details')),
                    'sortOrder' => (int) ($config['sortOrder'] ?? 0),
                    'fields' => $fields,
                ];
            }
        }

        usort($groups, static fn (array $first, array $second): int => $first['sortOrder'] <=> $second['sortOrder']);

        return $groups ?: null;
    }

    private function fields(UiComponentInterface $group, array $record, Product $product, array $attributes): ?array
    {
        $fields = [];
        $children = $group->getChildComponents();
        uasort($children, static fn (UiComponentInterface $first, UiComponentInterface $second): int =>
            (int) $first->getData('config/sortOrder') <=> (int) $second->getData('config/sortOrder'));
        foreach ($children as $child) {
            $config = (array) $child->getData('config');
            if (!($config['visible'] ?? true) || !empty($config['componentDisabled'])) {
                continue;
            }
            // Magento's store view edits and posts every row of such a list, so it stays in the store-view form.
            $rows = $this->translator->rowField($child, $record, $product, true);
            if ($rows !== false) {
                if ($rows === null) {
                    return null;
                }
                $fields[] = $rows;
                continue;
            }
            if (($config['dataType'] ?? null) === FixedProductTax::TYPE) {
                $field = $this->translator->fixedTaxField($child, $record, $product, true);
                if ($field === null) {
                    return null;
                }
                $fields[] = $field;
                continue;
            }
            $pair = $child instanceof Container ? $this->translator->scopedUseConfigField($child, $record) : false;
            if ($pair !== false) {
                $field = $pair === null ? null : $this->useConfigField($pair, $product, $attributes);
                if ($field === null) {
                    return null;
                }
                if ($field) {
                    $fields[] = $field;
                }
                continue;
            }
            if ($child instanceof Container && $child->getChildComponents()
                && empty($config['dataScope'])
                && in_array($config['component'] ?? '', ['', 'uiComponent', 'Magento_Ui/js/form/components/group'], true)
                && !array_filter(array_intersect_key($config, array_flip(['links', 'listens', 'imports', 'exports'])))
            ) {
                $nested = $this->fields($child, $record, $product, $attributes);
                if ($nested === null) {
                    return null;
                }
                $fields = [...$fields, ...$nested];
                continue;
            }

            $name = $child->getName();
            $attribute = $attributes[$name] ?? null;
            if ($child instanceof Field && !$attribute && empty($config['disabled']) && $name !== 'url_key_create_redirect'
                && !in_array(strtok((string) ($config['dataScope'] ?? $name), '.'), PreservedData::FIELDS, true)
            ) {
                // A field without an attribute, such as Commerce's "Set Product as New", has no store-view value of its
                // own: Magento's store-view form submits it as it is.
                $field = $this->translator->scopedField($child, $record);
                if ($field === null) {
                    return null;
                }
                $fields[] = $field;
                continue;
            }
            if (!$child instanceof Field || !$attribute || (!$attribute->isScopeStore() && !$attribute->isScopeWebsite())
                || $product->isLockedAttribute($name)
            ) {
                continue;
            }
            $urlKey = $name === 'url_key' && $group->getName() === 'container_url_key';
            $backend = (string) $attribute->getBackendModel();
            $supportedBackend = in_array($backend, self::BACKENDS, true)
                || ($this->scopedBackends[$backend] ?? false) === true
                || ($urlKey && $backend === Url::class);
            if (($config['service'] ?? null) !== ['template' => 'ui/form/element/helper/service']
                || ($config['dataScope'] ?? '') !== $name
                || !in_array($config['formElement'] ?? '', self::ELEMENTS, true)
                || !$supportedBackend
                || $this->preservedData->usesDefinitionDefault($attribute)
            ) {
                if ($attribute->getIsRequired() || !empty($config['required'])) {
                    return null;
                }
                continue;
            }

            $inherited = !$this->overridden->containsValue(
                ProductInterface::class,
                $product,
                $name,
                (int) $product->getStoreId()
            );
            $field = $this->translator->scopedField($child, $record, $product->getTypeId() === BundleType::TYPE_CODE);
            if ($field === null || $inherited !== !empty($config['disabled'])) {
                return null;
            }
            $field['inherit'] = [
                'name' => 'use_default[' . $name . ']',
                'value' => '1',
                'checked' => $inherited,
                'label' => __('Use Default Value'),
            ];
            $fields[] = $field;
            $redirect = $urlKey ? ($children['url_key_create_redirect'] ?? null) : null;
            if ($redirect && ($redirect->getData('config/visible') ?? true) && !$redirect->getData('config/componentDisabled')) {
                $translated = $this->translator->urlRedirect($redirect);
                if ($translated === null) {
                    return null;
                }
                $fields[] = $translated;
            }
        }

        return $fields;
    }

    /**
     * A "Use Config Settings" pair such as Enable RMA or Allow Gift Wrapping, with Magento's "Use Default Value".
     * Like other fields, a global pair stays out of the store-view form. A pair Magento shows without "Use Default
     * Value", such as the gift card information, posts as it is.
     *
     * @return array|false|null the field, false for a pair the store view does not edit, null when unsupported
     */
    private function useConfigField(array $pair, Product $product, array $attributes): array|false|null
    {
        $name = $pair['code'];
        $attribute = $attributes[$name] ?? null;
        if (!$attribute || (!$attribute->isScopeStore() && !$attribute->isScopeWebsite()) || $product->isLockedAttribute($name)) {
            return false;
        }
        if (!empty($pair['standalone'])) {
            return $pair['field'];
        }
        $backend = (string) $attribute->getBackendModel();
        $inherited = !$this->overridden->containsValue(ProductInterface::class, $product, $name, (int) $product->getStoreId());
        if ((!in_array($backend, self::BACKENDS, true) && ($this->scopedBackends[$backend] ?? false) !== true)
            || $inherited !== $pair['inherited']
        ) {
            return null;
        }
        // Magento submits the pair even while it uses the default value; the flag then resets with the inheritance.
        return $pair['field'] + ['inherit' => [
            'name' => 'use_default[' . $name . ']',
            'value' => '1',
            'checked' => $inherited,
            'label' => __('Use Default Value'),
        ]];
    }
}
