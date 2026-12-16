<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config;

use Hyva\AdminCompatibility\Model\Form\LegacyValidation;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Config\Model\Config\Structure;
use Magento\Config\Model\Config\Structure\Element\Section;
use Magento\Framework\Data\Form\AbstractForm;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Fieldset;

class SectionForm
{
    public function __construct(
        private readonly Structure $structure,
        private readonly RendererRegistry $renderers,
        private readonly PreparedFormFactory $formFactory,
        private readonly PaymentSection $payment,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly LockedRows $lockedRows
    ) {
    }

    /**
     * @param bool $withLocked Also the settings set at a wider scope, as read-only rows ('locked', see LockedRows).
     */
    public function get(string $section, bool $withLocked = false): ?array
    {
        if (!preg_match('/\A[a-zA-Z0-9_]+\z/', $section)) {
            return null;
        }
        $element = $this->structure->getElement($section);
        if (!$element instanceof Section || !$element->isVisible()) {
            return null;
        }
        if ($section !== 'payment' && !$this->renderers->supportsChildren($element)) {
            return null;
        }

        $form = $this->formFactory->create(['data' => ['section' => $section]]);
        $payment = $section === 'payment' ? $this->payment->getGroups($element, $form) : null;
        if ($payment !== null && !$payment['paths']) {
            $this->diagnostics->record('config-no-compatible-payment-groups', ['section' => $element->getId()]);
            return null;
        }

        $form->setData('included_group_paths', $payment['paths'] ?? null);
        $form->setData('paypal_activation', $payment['activation'] ?? null);
        $form->initForm();
        $groups = $this->getChildren($form->getForm(), $form);
        if ($groups === null) {
            return null;
        }
        if ($payment !== null) {
            if (!$groups) {
                $this->diagnostics->record('config-no-compatible-payment-groups', ['section' => $element->getId()]);
                return null;
            }
            if (!$this->hasCompleteDependencies($groups, $form) || !$this->hasRequestedField($form, $element->getId())) {
                return null;
            }
        }

        $values = $this->valuesById($groups);
        $groups = $this->markDependencyHidden($groups, $values);

        return [
            'id' => $section,
            'preparedId' => $element->getId(),
            'label' => (string) $element->getLabel(),
            'scope' => (string) $form->getScope(),
            'scopeCode' => (string) $form->getScopeCode(),
            'scopeId' => (int) $form->getScopeId(),
            'groups' => $groups,
            'locked' => $withLocked ? $this->lockedRows->collect($form, $values) : [],
            'partial' => $payment['partial'] ?? false,
            'paypalActivation' => $payment['activation'] ?? null,
            'paypalActivationLinks' => $payment['activationLinks'] ?? [],
        ];
    }

    /**
     * Judge the dependencies of the groups, fields and read-only rows again from the section's current values: a
     * recovered draft's, so the page prints them as config.js will show them and first paint is final.
     */
    public function judgeDependencies(array $section): array
    {
        $values = $this->valuesById($section['groups']);
        $section['groups'] = $this->markDependencyHidden($section['groups'], $values);
        foreach ($section['locked'] ?? [] as $groupId => $rows) {
            $section['locked'][$groupId] = $this->markDependencyHidden($rows, $values);
        }

        return $section;
    }

    /**
     * Every field's value by its element id, as config.js reads a dependency's source (a select's value, a
     * multiselect's first value).
     *
     * @param array $items
     * @return array<string, string>
     */
    private function valuesById(array $items): array
    {
        $values = [];
        foreach ($items as $item) {
            if (($item['kind'] ?? '') === 'group') {
                $values += $this->valuesById($item['items']);
            } elseif (isset($item['id']) && array_key_exists('value', $item)) {
                $value = is_array($item['value']) ? reset($item['value']) : $item['value'];
                $values[(string) $item['id']] = is_scalar($value) ? (string) $value : '';
            }
        }

        return $values;
    }

    /**
     * Mark the groups and fields whose dependencies the current values do not meet, so the page prints them hidden
     * and config.js, which applies the same rule, never hides them after the first paint.
     *
     * @param array $items
     * @param array<string, string> $values
     * @return array
     */
    private function markDependencyHidden(array $items, array $values): array
    {
        foreach ($items as $index => $item) {
            $items[$index]['dependencyHidden'] = !array_reduce(
                (array) ($item['depends'] ?? []),
                static fn (bool $met, array $rule): bool => $met && (!isset($values[$rule['id']])
                    || in_array($values[$rule['id']], array_map('strval', (array) $rule['values']), true)
                        !== (bool) ($rule['negative'] ?? false)),
                true
            );
            if (($item['kind'] ?? '') === 'group') {
                $items[$index]['items'] = $this->markDependencyHidden($item['items'], $values);
            }
        }

        return $items;
    }

    private function hasRequestedField(PreparedForm $form, string $sectionId): bool
    {
        $request = $form->getRequest();
        $group = $request->getParam('group');
        $field = $request->getParam('field');
        $supported = !is_string($group) || !is_string($field) || $group === '' || $field === ''
            || (bool) $form->getForm()->getElement(implode('_', [$sectionId, $group, $field]));
        if (!$supported) {
            $this->diagnostics->record('config-requested-field-unavailable', ['section' => $sectionId]);
        }
        return $supported;
    }

    private function hasCompleteDependencies(array $items, PreparedForm $form): bool
    {
        foreach ($items as $item) {
            foreach ($item['depends'] as $dependency) {
                if (!$form->getForm()->getElement($dependency['id'])) {
                    $this->diagnostics->record('config-missing-dependency', [
                        'element' => $item['id'], 'dependency' => $dependency['id'],
                    ]);
                    return false;
                }
            }
            if ($item['kind'] === 'group' && !$this->hasCompleteDependencies($item['items'], $form)) {
                return false;
            }
        }

        return true;
    }

    private function getChildren(AbstractForm $parent, PreparedForm $form): ?array
    {
        $items = [];
        foreach ($parent->getElements() as $element) {
            if ($element instanceof Fieldset) {
                $id = (string) $element->getId();
                $children = $this->getChildren($element, $form);
                if ($children === null) {
                    return null;
                }
                [$label, $description] = self::splitLegend((string) $element->getLegend());
                $items[] = [
                    'kind' => 'group',
                    'id' => $id,
                    'label' => $label,
                    'description' => $description,
                    'comment' => (string) $element->getComment(),
                    'expanded' => (bool) $element->getExpanded(),
                    'depends' => $form->getDependencies($id),
                    'items' => $children,
                ];
            } else {
                $field = $this->getField($element, $form);
                if ($field === null) {
                    return null;
                }
                if ($field['visible'] ?? true) {
                    $items[] = $field;
                }
            }
        }

        return $items;
    }

    private function getField(AbstractElement $field, PreparedForm $form): ?array
    {
        $config = (array) $field->getFieldConfig();
        $renderer = $this->renderers->resolve($config);
        if ($renderer === null) {
            return null;
        }

        $id = (string) $field->getId();
        $name = (string) $field->getName();
        $inheritName = preg_replace('/\[value\](\[\])?$/', '[inherit]', $name);
        $validation = $this->renderers->getValidationRules($config);
        $type = $config['type'] ?? $field->getType();
        $canInherit = $field->getCanUseWebsiteValue()
            || $field->getCanUseDefaultValue()
            || $field->getCanRestoreToDefault();
        $activation = $form->getData('paypal_activation');
        $isActivation = $id === ($activation['control'] ?? null);

        $path = $form->getFieldPath($id);
        $translated = $renderer->translate($field, $form, [
            'kind' => 'field',
            'id' => $id,
            'label' => (string) $field->getLabel(),
            'type' => $type,
            'comment' => (string) $field->getComment(),
            'pathHint' => (string) ($config['path_hint'] ?? ''),
            'configPath' => $path,
            'backendModel' => ltrim($config['backend_model'] ?? '', '\\'),
            'hint' => (string) $field->getHint(),
            'tooltip' => (string) $field->getTooltip(),
            'scopeLabel' => (string) $field->getScopeLabel(),
            'name' => $name,
            'valueName' => str_ends_with($name, '[]') ? substr($name, 0, -2) : $name,
            'value' => $field->getValue(),
            'options' => (array) $field->getValues(),
            // <attribute type="hyva_admin_steps">1</attribute> in system.xml: a select whose options are an ordered scale.
            'steps' => ($config['type'] ?? '') === 'select' && !empty($config['hyva_admin_steps']),
            'inheritName' => $inheritName,
            'inherit' => $canInherit && (bool) $field->getInherit(),
            'canInherit' => $canInherit,
            'inheritLabel' => $this->getInheritLabel($field),
            'inheritDisabled' => (bool) $field->getIsDisableInheritance(),
            'disabled' => (bool) $field->getDisabled(),
            'readonly' => (bool) ($field->getReadonly() || $field->getIsDisableInheritance()),
            'canBeEmpty' => (bool) $field->getCanBeEmpty(),
            // required-entry, required-number, or validate-select on a choice (as on Magento's legacy forms).
            'required' => in_array('required-number', $validation, true) || array_filter(
                $validation,
                static fn (string $rule): bool => LegacyValidation::requires($rule, (string) $type)
            ) !== [],
            'optionalForActivation' => ($config['frontend_class'] ?? '') === 'not-required',
            'paypalActivation' => $isActivation,
            'paypalSwitchLabel' => $isActivation ? ($activation['switch']['label'] ?? '') : '',
            'paypalDisablesStandalone' => $isActivation && !empty($activation['standalone']['enabled']),
            'validation' => $validation,
            'depends' => $this->payment->normaliseExpressDependencies($config['path'] ?? '', $form->getDependencies($id)),
        ]);
        if ($translated === null) {
            $this->diagnostics->record('config-renderer-declined', [
                'path' => $path, 'renderer' => $renderer::class, 'element' => $field::class,
            ]);
        }
        return $translated;
    }

    /**
     * A group's legend as plain text: its title, and the description some modules put after it in markup (PayPal's
     * "PayPal All-in-One Payment Solutions&nbsp;<i>Accept and process credit cards…</i>", which Magento prints as
     * the title with a smaller line beside it).
     *
     * @return array{0: string, 1: string} The title and the description ('' when there is none).
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- A pure text helper, also used by tests.
    public static function splitLegend(string $legend): array
    {
        $plain = static fn (string $html): string => trim((string) preg_replace(
            '/\s+/u',
            ' ',
            // phpcs:ignore Magento2.Functions.DiscouragedFunction -- Decode rendered labels for plain text.
            str_replace("\u{00A0}", ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'))
        ));
        $tag = strpos($legend, '<');
        if ($tag === false) {
            return [$plain($legend), ''];
        }
        $title = $plain(substr($legend, 0, $tag));
        if ($title === '') {
            return [$plain($legend), ''];
        }

        return [$title, $plain(substr($legend, $tag))];
    }

    private function getInheritLabel(AbstractElement $field): string
    {
        if ($field->getCanUseWebsiteValue()) {
            return (string) __('Use Website');
        }

        return $field->getCanUseDefaultValue() ? (string) __('Use Default') : (string) __('Use system value');
    }
}
