<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminCompatibility\Ui\PickerConfig;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\Phrase;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\DataSource;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;

class UiFields
{
    private const ELEMENTS = [
        'input' => ['text', 'abstract'],
        'hidden' => ['hidden', 'abstract'],
        'textarea' => ['textarea', 'textarea'],
        'select' => ['select', 'select'],
        'multiselect' => ['multiselect', 'multiselect'],
        'checkbox' => ['checkbox', 'single-checkbox'],
        // Checkboxes, or radios when `multiple` is off; checkboxSet() works out which.
        'checkboxset' => ['checkboxes', 'checkbox-set'],
    ];
    private const VALIDATION = ['required-entry', 'min_text_length', 'max_text_length'];
    // Stock Magento_Ui rules the shared text input (product/field.phtml) enforces itself: number type, min and step,
    // the URL and hyphen patterns, and the marginal whitespace and greater-than-zero checks (legacy-form.js). A custom
    // element template does not get them.
    private const TEXT_VALIDATION = [
        'no-marginal-whitespace', 'validate-number', 'validate-digits', 'validate-integer', 'validate-zero-or-greater',
        'validate-greater-than-zero', 'validate-url', 'validate-trailing-hyphen',
    ];
    private const NESTED_SCOPE = '/\A[a-zA-Z][a-zA-Z0-9_]*(?:\.[a-zA-Z0-9_]+){1,2}\z/';
    private readonly FieldBehavior $behavior;

    public function __construct(
        private readonly UiDynamicRows $dynamicRows,
        private readonly FieldExtensions $extensions,
        private readonly Compatibility $compatibility,
        private readonly ListingPicker $picker,
        ?FieldBehavior $behavior = null
    ) {
        $this->behavior = $behavior ?? new FieldBehavior();
    }

    public function translate(
        UiComponentInterface $form,
        array $record,
        string $prefix,
        array $patterns = [],
        array $switchers = [],
        bool $allowDynamicRows = false,
        ?ThemeInterface $theme = null,
        string $formScope = ''
    ): ?array {
        return $this->translateFields(
            $form,
            $record,
            $prefix,
            $patterns,
            $switchers,
            $allowDynamicRows,
            $theme,
            formScope: $formScope
        );
    }

    public function supports(
        UiComponentInterface $form,
        callable $unsupported,
        array $switchers = [],
        bool $allowDynamicRows = false,
        ?ThemeInterface $theme = null,
        string $formScope = ''
    ): bool {
        return $this->translateFields(
            $form,
            null,
            '',
            [],
            $switchers,
            $allowDynamicRows,
            $theme,
            $unsupported,
            $formScope
        ) !== null;
    }

    private function translateFields(
        UiComponentInterface $form,
        ?array $record,
        string $prefix,
        array $patterns,
        array $switchers,
        bool $allowDynamicRows,
        ?ThemeInterface $theme,
        ?callable $unsupported = null,
        string $formScope = ''
    ): ?array {
        $groups = [];
        $hidden = [];
        $owned = [];
        $handles = [];
        $names = ['form_key' => true, 'back' => true];
        $roots = [];
        $namespace = (string) $form->getContext()->getNamespace();
        $tabbed = (((array) $form->getData('layout'))['type'] ?? null) === 'tabs';
        foreach (FieldBehavior::ordered($form) as $group) {
            if ($group instanceof DataSource) {
                continue;
            }
            $config = (array) $group->getData('config');
            // A module's own section comes first. Otherwise a stock listing picker is translated without registration.
            $section = $this->compatibility->section($namespace, (string) $group->getName());
            $automatic = $section === null && $allowDynamicRows && $this->picker->matches($group);
            if ($section !== null || $automatic) {
                $label = $this->text($config['label'] ?? '');
                $blocked = null;
                $native = null;
                // A section reads and posts top-level record keys, which a form-level data scope moves.
                if ($label !== null && $this->isCore($group, Fieldset::class) && empty($config['dataScope'])
                    && $formScope === ''
                ) {
                    $native = $automatic
                        ? $this->picker->translate($group, $record, $blocked)
                        : $section->translate($group, $record, $namespace);
                }
                if ($native === null || $this->extensions->resolveTemplate($native->template, $theme) === null
                    || array_filter($native->recordKeys, static fn (mixed $key): bool =>
                        !is_string($key) || isset($names[$key]) || isset($roots[$key]))
                ) {
                    if ($unsupported !== null) {
                        $unsupported($blocked ?? $group, $automatic ? 'form-control-unsupported' : 'form-section-unsupported');
                    }
                    return null;
                }
                $handles = [...$handles, ...$native->handles];
                $names += array_fill_keys($native->recordKeys, true);
                $owned = [...$owned, ...$native->recordKeys];
                $groups[] = [
                    'label' => $native->label ?? $label,
                    'fields' => [],
                    'section' => ['template' => $native->template, 'data' => $native->data],
                ];
                continue;
            }
            if (($label = $this->fieldsetLabel($group, $record, true)) === null) {
                if ($unsupported !== null) {
                    $unsupported($group);
                }
                return null;
            }
            // A top-level fieldset's own data scope ("general") nests its fields' values, which post as general[field].
            // Magento's "tabs" form layout gives each top-level fieldset its name as data scope.
            $scope = (string) ($config['dataScope'] ?? '');
            if ($tabbed) {
                if ($scope !== '' || $formScope !== '') {
                    if ($unsupported !== null) {
                        $unsupported($group);
                    }
                    return null;
                }
                $scope = (string) $group->getName();
            }
            // A form-level data scope ("data.general" is "general" here) comes before the fieldset's, as Magento's
            // layout joins them: data.general.<fieldset scope>.<field>, posted as general[...].
            if ($formScope !== '') {
                $scope = $formScope . ($scope !== '' ? '.' . $scope : '');
            }

            $fields = [];
            foreach ($this->controls($group, $record) as $component) {
                $config = $this->extensions->configuration($component);
                $id = spl_object_id($component);
                if (isset($switchers['sources'][$id])) {
                    unset($config['switcherConfig']);
                }
                $isDynamicRows = $allowDynamicRows && ($config['componentType'] ?? null) === 'dynamicRows';
                $name = $isDynamicRows ? $component->getName() : ($config['dataScope'] ?? $component->getName());
                if ($scope !== '' && is_string($name)) {
                    $name = $isDynamicRows ? null : $scope . '.' . $name;
                }
                $field = null;
                $reason = 'form-controls-unsupported';
                $detail = [];
                // A nested data scope such as "store_labels.1" posts as store_labels[1], as Magento's form serializer does.
                $nested = !$isDynamicRows && is_string($name) && preg_match(self::NESTED_SCOPE, $name) === 1;
                $supportedName = is_string($name) && !isset($names[$name]) && ($nested
                    ? !isset($names[explode('.', $name)[0]])
                    : preg_match('/\A[a-zA-Z][a-zA-Z0-9_]*\z/', $name) && !isset($roots[$name]));
                if ($supportedName && $isDynamicRows) {
                    $field = $this->dynamicRows->translate($component, $record, $prefix);
                } elseif ($supportedName && $component instanceof Field && !$component->getChildComponents()) {
                    $javascript = (array) $component->getData('js_config');
                    $componentName = $config['component'] ?? $javascript['component'] ?? '';
                    $parentElement = $config['formElement'] ?? null;
                    if ($this->compatibility->usesOriginal($namespace . '.' . $name, is_string($componentName) ? $componentName : '')) {
                        if ($unsupported !== null) {
                            $unsupported($component, 'form-original-requested');
                        }
                        return null;
                    }
                    $config = $this->extensions->prepareField($config, $theme);
                    if ($config === null) {
                        if ($unsupported !== null) {
                            $unsupported($component, 'form-field-renderer-unsupported');
                        }
                        return null;
                    }
                    $adapter = is_string($componentName)
                        ? $this->extensions->valueAdapter($namespace . '.' . $name, $componentName, $config) : null;
                    $adapted = $adapter?->prepare(
                        $config,
                        $this->recordValue($record, $name) ?? $config['value'] ?? null,
                        $record !== null
                    );
                    if ($adapter !== null && ($adapted === null || !$this->isCore($component, Field::class)
                        || ($javascript['extends'] ?? $parentElement) !== $parentElement || isset($switchers['targets'][$id])
                        || $this->extensions->resolveTemplate($adapted->template, $theme) === null)
                    ) {
                        if ($unsupported !== null) {
                            $unsupported($component, 'form-field-renderer-unsupported');
                        }
                        return null;
                    }
                    if ($adapted !== null) {
                        $config['nativePresentation'] = ['nativeTemplate' => $adapted->template, 'parameters' => $adapted->parameters];
                    }
                    $element = $config['formElement'] ?? '';
                    $declared = $config['component'] ?? $javascript['component'] ?? '';
                    $standard = is_string($element) && isset(self::ELEMENTS[$element])
                        && $declared === 'Magento_Ui/js/form/element/' . self::ELEMENTS[$element][1];
                    $nativeTemplate = $config['nativePresentation']['nativeTemplate'] ?? (!$standard && is_string($declared)
                        ? $this->extensions->template($declared, $config, $theme) : null);
                    $allowedJs = !isset($javascript['component']) || $javascript['component'] === $componentName
                        ? ['extends', 'component'] : ['extends'];
                    if (!$standard && $nativeTemplate === null) {
                        $reason = 'form-field-renderer-unsupported';
                    } elseif (!array_diff(array_keys($javascript), $allowedJs)
                        && ($nativeTemplate !== null || ($javascript['extends'] ?? $parentElement) === $parentElement)
                    ) {
                        $rules = $config['validation'] ?? [];
                        $known = [...self::VALIDATION, ...array_keys($patterns)];
                        if ($element === 'input' && $nativeTemplate === null) {
                            $known = [...$known, ...self::TEXT_VALIDATION];
                        }
                        $validation = is_string($element) && is_array($rules)
                            ? $this->extensions->validation($element, $rules, $known, $namespace . '.' . $name)
                            : null;
                        if ($validation === null) {
                            $reason = 'form-field-validator-unsupported';
                            $active = is_array($rules) ? array_keys(array_filter($rules)) : [];
                            $detail = ['rule' => (string) (array_values(array_diff($active, $known))[0] ?? $active[0] ?? '')];
                        } else {
                            $field = $this->translateField(
                                $config,
                                $name,
                                $record,
                                $prefix,
                                $patterns,
                                $switchers['targets'][$id] ?? [],
                                $nativeTemplate,
                                $validation,
                                $adapted
                            );
                        }
                    }
                }
                if ($field === null) {
                    if ($unsupported !== null) {
                        $unsupported($component, $reason, $detail);
                    }
                    return null;
                }
                $names[$name] = true;
                if ($nested) {
                    $roots[explode('.', $name)[0]] = true;
                }
                if ($field['type'] === 'hidden') {
                    $hidden[] = $field;
                } else {
                    $fields[] = $field;
                }
            }
            if ($fields) {
                $groups[] = ['label' => $label, 'fields' => $fields];
            }
        }

        if (!$groups && $unsupported !== null) {
            $unsupported($form);
        }
        return $groups ? ['groups' => $groups, 'hidden' => $hidden, 'owned' => $owned, 'handles' => array_values(array_unique($handles))] : null;
    }

    private function translateField(
        array $config,
        string $name,
        ?array $record,
        string $prefix,
        array $patterns,
        array $effects,
        ?string $nativeTemplate,
        array $extensionValidation,
        ?NativeFieldValue $adapted = null
    ): ?array {
        $element = $adapted ? 'input' : ($config['formElement'] ?? '');
        $validation = $config['validation'] ?? [];
        // The field template tests these rules with isset(); a rule switched off must not reach it.
        foreach (is_array($validation) ? self::TEXT_VALIDATION : [] as $rule) {
            if (empty($validation[$rule])) {
                unset($validation[$rule]);
            }
        }
        $value = $adapted?->value ?? $this->recordValue($record, $name) ?? $config['value'] ?? $config['default'] ?? '';
        if (!is_string($element) || !isset(self::ELEMENTS[$element])
            || (!in_array($element, ['multiselect', 'checkboxset'], true) && !is_scalar($value))
            || $this->behavior->has($config) || (!empty($config['disabled']) && empty($effects['enabled'])
                && !in_array($element, ['input', 'textarea'], true))
            || (!empty($config['readonly']) && empty($config['nativePresentation']))
        ) {
            return null;
        }
        if ($record === null && !$this->supportsValidation($validation, $element)) {
            return null;
        }
        [$type] = self::ELEMENTS[$element];
        $template = match ($element) {
            'hidden' => 'ui/form/element/hidden',
            'checkboxset' => 'ui/form/element/checkbox-set',
            default => 'ui/form/field',
        };
        if (($config['template'] ?? 'ui/form/field') !== $template
            || ($adapted === null && $type !== 'hidden' && $this->hasUntranslatedFieldContent($config))
            || ($nativeTemplate === null && !in_array($config['elementTmpl'] ?? '', ['', 'ui/form/element/' . $element], true))
        ) {
            return null;
        }

        $visible = $type !== 'hidden' && ($config['visible'] ?? true);
        $renderControl = $visible || isset($effects['visible']);
        $label = $this->text($config['label'] ?? $config['description'] ?? '');
        $notice = $this->text($config['notice'] ?? $config['tooltip']['description'] ?? '');
        $patternRules = array_intersect_key($patterns, array_filter($validation));
        if ($label === null || $notice === null || ($renderControl ? $label === '' : !in_array($type, ['text', 'hidden'], true))
            || ($patternRules && (!$renderControl || $type !== 'text' || count($patternRules) !== 1))
            || ((!empty($config['nativePresentation']['readOnly']) || !empty($config['nativePresentation']['displayText'])) && $effects)
            || (!$renderControl && $effects)
            || (!$renderControl && ($nativeTemplate !== null || $extensionValidation))
            || ($patternRules && $extensionValidation)
        ) {
            return null;
        }
        $options = in_array($type, ['select', 'multiselect'], true) ? $config['options'] ?? null : [];
        if (!is_array($options)) {
            return null;
        }
        if ($type === 'multiselect') {
            if (($config['captionValue'] ?? '') !== '') {
                return null;
            }
            $options = array_filter($options, static fn (mixed $option): bool =>
                !is_array($option) || !array_key_exists('value', $option) || !in_array($option['value'], [null, ''], true));
            $value = $this->multiselectValue($value);
            if ($value === []) {
                $value = $this->multiselectValue($config['default'] ?? '');
            }
            if ($value === null) {
                return null;
            }
        }
        if ($type === 'select') {
            // Magento's select element without a caption selects its first option, which the form then posts.
            $value = SelectInitialValue::resolve($value, $config, $options) ?? '';
        }
        if ($record !== null && in_array($type, ['select', 'multiselect'], true)) {
            foreach ((array) $value as $selected) {
                if (!$this->hasOption($options, (string) $selected)) {
                    return null;
                }
            }
        }
        if ($element === 'checkboxset') {
            $set = $effects ? null : $this->checkboxSet($config, $this->recordValue($record, $name), $record !== null);
            if ($set === null) {
                return null;
            }
            [$type, $options, $value] = $set;
        }
        $field = [
            'type' => $renderControl ? $type : 'hidden',
            'id' => $prefix . '-' . str_replace('.', '-', $name),
            'name' => $this->postName($name),
            'scope' => $name,
            'scopeLabel' => '',
            'label' => $label,
            'notice' => $notice,
            'value' => in_array($type, ['multiselect', 'checkboxes'], true) ? $value : (string) $value,
            'options' => $options,
            'required' => !empty($validation['required-entry']),
            'disabled' => !empty($config['disabled']),
            'validation' => array_diff_key($validation, $patternRules),
            'omitUntouched' => false,
            'preserveDisabled' => $adapted === null && !empty($config['disabled']) && empty($effects['enabled']),
        ] + ($config['nativePresentation'] ?? []) + $extensionValidation;
        if ($nativeTemplate !== null) {
            $field['nativeTemplate'] = $nativeTemplate;
        } elseif ($renderControl && $field['required'] && in_array($type, ['text', 'textarea'], true)
            && !$extensionValidation && empty($field['displayText'])
        ) {
            $field['rejectBlankText'] = true;
        }
        if ($renderControl && !$visible) {
            $field['hidden'] = true;
        }
        if ($patternRules) {
            $field['pattern'] = reset($patternRules);
        }
        if ($type === 'multiselect' && count($value) > 1) {
            $field['preserveMultiselectOrder'] = true;
        }
        if ($type === 'checkbox') {
            $map = $config['valueMap'] ?? ['false' => false, 'true' => true];
            if (!is_array($map) || !isset($map['true'], $map['false']) || $map['true'] === $map['false']
                || !is_scalar($map['true']) || !is_scalar($map['false']) || $field['required']
            ) {
                return null;
            }
            $field['valueMap'] = array_map($this->formValue(...), $map);
            $checked = in_array($value, [$map['true'], $field['valueMap']['true']], true);
            $field['value'] = $field['valueMap'][$checked ? 'true' : 'false'];
        }
        return $field;
    }

    private function supportsValidation(array $rules, string $element): bool
    {
        $lengths = array_intersect_key($rules, ['min_text_length' => true, 'max_text_length' => true]);
        if (!$lengths) {
            return true;
        }
        if (!in_array($element, ['input', 'textarea'], true)) {
            return false;
        }
        foreach ($lengths as $length) {
            if (filter_var($length, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === false) {
                return false;
            }
        }

        return ($lengths['min_text_length'] ?? 0) <= ($lengths['max_text_length'] ?? PHP_INT_MAX);
    }

    /**
     * The fieldset label, or null when the fieldset carries behaviour or data scope the native form cannot reproduce.
     */
    private function fieldsetLabel(UiComponentInterface $group, ?array $record, bool $ownScope = false): ?string
    {
        $config = (array) $group->getData('config');
        $label = $this->text($config['label'] ?? '');
        $scope = $config['dataScope'] ?? '';
        if ($label === null || !$this->isCore($group, Fieldset::class) || $this->behavior->has($config)
            || (!empty($scope) && (!$ownScope || !is_string($scope) || !preg_match('/\A[a-zA-Z][a-zA-Z0-9_]*\z/', $scope)))
            || ($label === '' && array_diff(array_keys($config), ['label', 'sortOrder', 'visible']))
            || ($record === null && $group->getData('js_config/component') !== 'Magento_Ui/js/form/components/fieldset')
            || (isset($config['visible']) && !$config['visible'])
            || !empty($config['disabled'])
        ) {
            return null;
        }
        return $label;
    }

    /**
     * A fieldset's controls in order. A plain nested fieldset (a data provider modifier's store view labels, for
     * example) contributes its own controls in its place; any other nested component is returned for the caller to judge.
     *
     * @return UiComponentInterface[]
     */
    private function controls(UiComponentInterface $group, ?array $record): array
    {
        $controls = [];
        foreach (FieldBehavior::ordered($group) as $component) {
            if ($component instanceof Fieldset && $component->getChildComponents()
                && $this->fieldsetLabel($component, $record) !== null
            ) {
                foreach ($this->controls($component, $record) as $control) {
                    $controls[] = $control;
                }
            } else {
                $controls[] = $component;
            }
        }
        return $controls;
    }

    private function recordValue(?array $record, string $scope): mixed
    {
        $value = $record;
        foreach (explode('.', $scope) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return null;
            }
            $value = $value[$key];
        }
        return $value;
    }

    private function postName(string $scope): string
    {
        $keys = explode('.', $scope);
        return array_shift($keys) . implode('', array_map(static fn (string $key): string => '[' . $key . ']', $keys));
    }

    private function isCore(UiComponentInterface $component, string $class): bool
    {
        return ($component instanceof InterceptorInterface ? get_parent_class($component) : $component::class) === $class;
    }

    private function hasUntranslatedFieldContent(array $config): bool
    {
        foreach (['additionalInfo', 'addbefore', 'addafter'] as $name) {
            if (!in_array($config[$name] ?? null, [null, false, '', 0, 0.0], true)) {
                return true;
            }
        }
        return false;
    }

    private function multiselectValue(mixed $value): ?array
    {
        if (is_string($value)) {
            $value = $value === '' ? [] : explode(',', $value);
        }
        if (!is_array($value) || !array_is_list($value)) {
            return null;
        }
        foreach ($value as $option) {
            if (!is_string($option) && !is_int($option)) {
                return null;
            }
        }
        $values = array_map('strval', $value);
        return count(array_unique($values)) === count($values) ? $values : null;
    }

    /**
     * A stock checkbox set as [type, options, starting value], or null when the native group cannot match it.
     *
     * The native group must show and post what Magento's checkbox-set element does. Its template ticks an input
     * through Knockout's checked binding, which compares the input's text value strictly: a stored 1 ticks nothing
     * while "1" ticks the option. With `multiple` the value is a list Magento takes from the record when it is a list,
     * else from `default`, else from `value`, else empty; any other stored value is dropped for an empty list, so such
     * a record keeps the original form. Without `multiple` the value is one string, empty while no radio is chosen.
     *
     * @param array $config
     * @param mixed $recorded The record's value, null when it has none.
     * @param bool $hasRecord Whether a record is being shown, so the value must match an option.
     * @return array{0:string,1:list<array{value:string,label:string}>,2:string|list<string>}|null
     */
    private function checkboxSet(array $config, mixed $recorded, bool $hasRecord): ?array
    {
        $multiple = $config['multiple'] ?? null;
        $options = $config['options'] ?? null;
        if (!is_bool($multiple) || !is_array($options) || !array_is_list($options)) {
            return null;
        }
        $choices = [];
        foreach ($options as $option) {
            // An option group's value is a list of options, which the element does not show.
            $value = is_array($option) ? $option['value'] ?? null : null;
            $label = is_array($option) ? $option['label'] ?? '' : null;
            $label = is_int($label) || is_float($label) ? (string) $label : $this->text($label);
            if ((!is_string($value) && !is_int($value)) || $label === null || isset($choices[(string) $value])) {
                return null;
            }
            $choices[(string) $value] = ['value' => (string) $value, 'label' => $label];
        }
        if ($multiple) {
            if (!in_array($recorded, [null, ''], true) && !is_array($recorded)) {
                return null;
            }
            $value = [];
            foreach ([$recorded, $config['default'] ?? null, $recorded ?? $config['value'] ?? null] as $candidate) {
                if (is_array($candidate)) {
                    $value = $candidate;
                    break;
                }
            }
            if (!array_is_list($value) || array_filter($value, static fn (mixed $item): bool => !is_string($item))
                || count(array_unique($value)) !== count($value)
            ) {
                return null;
            }
        } else {
            $value = $recorded ?? $config['value'] ?? $config['default'] ?? '';
            if (!is_string($value)) {
                return null;
            }
        }
        // A stored value without its option would post without showing.
        foreach ($hasRecord ? (array) $value : [] as $selected) {
            if (!isset($choices[$selected]) && ($multiple || $selected !== '')) {
                return null;
            }
        }

        return [$multiple ? 'checkboxes' : 'radios', array_values($choices), $value];
    }

    private function hasOption(array $options, string $value): bool
    {
        foreach (PickerConfig::optionGroups($options) as $group) {
            foreach ($group as $option) {
                if (isset($option['value']) && is_scalar($option['value']) && (string) $option['value'] === $value
                    && empty($option['disabled'])
                ) {
                    return true;
                }
            }
        }
        return false;
    }

    private function formValue(mixed $value): string
    {
        return is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) || $value instanceof Phrase ? (string) $value : null;
    }
}
