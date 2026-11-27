<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Backend\Block\Store\Switcher\Form\Renderer\Fieldset as StoreSwitcherFieldset;
use Magento\Backend\Block\Store\Switcher\Form\Renderer\Fieldset\Element as StoreSwitcherElement;
use Magento\Backend\Block\Widget\Form\Renderer;
use Magento\Framework\Data\Form;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Editablemultiselect;
use Magento\Framework\Data\Form\Element\Fieldset;
use Magento\Framework\Data\Form\Element\Multiselect;
use Magento\Framework\Data\Form\Element\Note;
use Magento\Framework\Interception\InterceptorInterface;

class LegacyFields
{
    public function translate(Form $form): ?array
    {
        $groups = [];
        $hidden = [];
        $names = ['form_key' => true];
        foreach ($form->getElements() as $element) {
            if (!$element instanceof Fieldset) {
                $field = $this->field($element);
                if ($field === null || $field['type'] !== 'hidden' || (!$field['disabled'] && isset($names[$field['name']]))) {
                    return null;
                }
                if (!$field['disabled']) {
                    $names[$field['name']] = true;
                }
                $hidden[] = $field;
                continue;
            }
            $storeScope = $this->isStoreScope($element);
            if ((!$storeScope && $this->hasCustomRenderer($element)) || $element->getBeforeElementHtml() || $element->getAfterElementHtml()) {
                return null;
            }
            $fields = [];
            foreach ($element->getElements() as $child) {
                if ($storeScope && $child instanceof Note) {
                    $heading = $child->getFieldsetHtmlClass();
                    if (!in_array($heading, ['website', 'store-group'], true) || $this->hasCustomRenderer($child)
                        || $child->getText() || $child->getBeforeElementHtml() || $child->getAfterElementHtml()
                    ) {
                        return null;
                    }
                    $fields[] = ['type' => 'scope_heading', 'label' => (string) $child->getLabel(), 'scope' => $heading];
                    continue;
                }
                $field = $this->field($child);
                if ($field === null || (!$field['disabled'] && isset($names[$field['name']]))) {
                    return null;
                }
                if (!$field['disabled']) {
                    $names[$field['name']] = true;
                }
                $fields[] = $field;
            }
            $groups[] = ['label' => (string) ($element->getLegend() ?: __('Details')), 'fields' => $fields];
        }

        return $groups ? ['groups' => $groups, 'hidden' => $hidden] : null;
    }

    public function field(AbstractElement $element): ?array
    {
        $type = $element instanceof Multiselect ? 'multiselect' : $element->getType();
        $value = $type === 'password' ? '' : ($element->getValue() ?? '');
        $name = (string) $element->getName();
        if ($type === 'multiselect' && str_ends_with($name, '[]')) {
            $name = substr($name, 0, -2);
        }
        if (!in_array($type, ['text', 'hidden', 'select', 'multiselect', 'textarea', 'checkbox', 'password'], true)
            || ($element instanceof Editablemultiselect && ($element->getSelectConfig() || $element->getElementJsClass()))
            || !preg_match('/\A[a-zA-Z0-9_]+(?:\[[a-zA-Z0-9_]+\])*\z/', $name)
            || (!is_scalar($value) && !($type === 'multiselect' && is_array($value)
                && count($value) === count(array_filter($value, 'is_scalar'))))
            || $this->hasCustomRenderer($element) || $element->getBeforeElementHtml() || $element->getAfterElementHtml()
            || $element->getData('data-validate') || $element->getReadonly() || $element->getStyle()
            || array_filter(array_intersect_key($element->getData(), array_flip(['onclick', 'onchange', 'onblur', 'onfocus', 'onkeydown'])))
            || str_contains((string) $element->getNote(), '<')
        ) {
            return null;
        }
        $classes = preg_split('/\s+/', trim((string) $element->getClass()), -1, PREG_SPLIT_NO_EMPTY);
        $validation = [];
        if (ctype_digit((string) $element->getMaxlength())) {
            $validation['max_text_length'] = (int) $element->getMaxlength();
        }
        foreach ($classes as $class) {
            if (preg_match('/\Amaximum-length-(\d+)\z/', $class, $matches)) {
                $validation['max_text_length'] = min($validation['max_text_length'] ?? PHP_INT_MAX, (int) $matches[1]);
            } elseif (in_array($type, ['text', 'textarea'], true) && preg_match('/\Aminimum-length-(\d+)\z/', $class, $matches)) {
                $validation['min_text_length'] = max($validation['min_text_length'] ?? 0, (int) $matches[1]);
            } elseif ($type === 'password' && preg_match('/\Aadmin-password-min-(\d+)\z/', $class, $matches)) {
                $validation['password_minimum'] = (int) $matches[1];
            } elseif ($type === 'password' && in_array($class, ['validate-admin-password', 'validate-cpassword', 'validate-current-password'], true)) {
                $validation[$class] = true;
            } elseif ($type === 'text' && $class === 'validate-email') {
                $type = 'email';
            } elseif ($class === 'validate-not-negative-number') {
                $validation['validate-zero-or-greater'] = true;
            } elseif (in_array($class, ['validate-number', 'validate-zero-or-greater', 'validate-digits', 'validate-url', 'validate-code'], true)) {
                $validation[$class] = true;
            } elseif (!in_array($class, ['input-text', 'input-select', 'select', 'multiselect', 'required-entry', 'validate-length'], true)) {
                return null;
            }
        }
        if (in_array('validate-length', $classes, true) && !isset($validation['max_text_length']) && !isset($validation['min_text_length'])) {
            return null;
        }
        $options = in_array($type, ['select', 'multiselect'], true) ? $this->options($element->getValues()) : [];
        if ($options === null) {
            return null;
        }

        $field = [
            'id' => 'legacy-form-' . $element->getId(),
            'name' => $name,
            'scope' => $name,
            'scopeLabel' => '',
            'label' => (string) $element->getLabel(),
            'notice' => (string) $element->getNote(),
            'type' => $type,
            'value' => $value,
            'options' => $options,
            'required' => (bool) $element->getRequired() || in_array('required-entry', $classes, true),
            'disabled' => (bool) $element->getDisabled(),
            'validation' => $validation,
            'omitUntouched' => false,
            'omitEmptySentinel' => !$element->getCanBeEmpty(),
        ];
        if ($type === 'checkbox') {
            $field['valueMap'] = ['true' => $value, 'false' => ''];
            $field['value'] = $element->getChecked() ? $value : '';
            $field['omitUnchecked'] = true;
        } elseif ($type === 'password') {
            $field['autocomplete'] = isset($validation['validate-current-password']) ? 'current-password' : 'new-password';
        }

        return $field;
    }

    private function isStoreScope(Fieldset $element): bool
    {
        $renderer = $element->getRenderer();

        return $renderer instanceof StoreSwitcherFieldset
            && in_array($renderer::class, [StoreSwitcherFieldset::class, StoreSwitcherFieldset::class . '\\Interceptor'], true)
            && $renderer->getTemplate() === 'Magento_Backend::store/switcher/form/renderer/fieldset.phtml'
            && !$element->getFieldsetContainerId() && !$element->getNoContainer() && !$element->getHeaderBar()
            && !$element->getComment() && !$element->hasHtmlContent();
    }

    private function hasCustomRenderer(AbstractElement $element): bool
    {
        $renderer = $element->getRenderer();
        if (!$renderer) {
            return false;
        }
        $class = $renderer instanceof InterceptorInterface ? get_parent_class($renderer) : $renderer::class;

        if ($element->getType() === 'select' && in_array($class, [StoreSwitcherElement::class, StoreSwitcherElement::class . '\\Interceptor'], true)) {
            return false;
        }

        return !in_array($class, [Renderer\Element::class, Renderer\Fieldset::class, Renderer\Fieldset\Element::class], true);
    }

    public function options(mixed $values, bool $canGroup = true): ?array
    {
        if (!is_array($values)) {
            return null;
        }
        $options = [];
        foreach ($values as $key => $value) {
            $option = is_array($value) ? $value : ['value' => $key, 'label' => $value];
            if (($option['__disableTmpl'] ?? null) === true) {
                unset($option['__disableTmpl']);
            }
            if (!isset($option['label'], $option['value']) || array_diff_key($option, [
                'value' => true, 'label' => true, 'disabled' => true,
            ])) {
                return null;
            }
            if (!is_scalar($option['value'])) {
                $option['value'] = $canGroup ? $this->options($option['value'], false) : null;
                if ($option['value'] === null) {
                    return null;
                }
            }
            $options[] = $option;
        }

        return $options;
    }
}
