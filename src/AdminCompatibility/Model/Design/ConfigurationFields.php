<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Design;

use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Magento\Framework\Phrase;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Theme\Ui\Component\Design\Config\SearchRobots\ResetButton;
use Magento\Ui\Component\DataSource;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;

class ConfigurationFields
{
    private const COMPONENTS = ['input' => 'abstract', 'textarea' => 'textarea', 'select' => 'select'];
    private const FIELD_CONFIG = [
        'formElement', 'component', 'template', 'dataType', 'dataScope', 'label', 'notice', 'options',
        'sortOrder', 'default', 'showFallbackReset', 'scopeLabel', 'required', 'validation', 'disabled',
        'is_disable_inheritance', 'visible', 'addafter', 'elementTmpl',
    ];
    private const VALIDATION = [
        'required-entry', 'validate-digits', 'validate-number', 'validate-no-html-tags', 'validate-image-size-range',
        'max_text_length',
    ];

    public function __construct(
        private readonly LegacyFields $options,
        private readonly ConfigurationImages $images,
        private readonly ConfigurationRules $rules
    ) {
    }

    public function translate(UiComponentInterface $form, array $record): ?array
    {
        $seen = [];
        $groups = $this->groups($form, $record, $seen);

        return $groups && count($seen) === count($record) ? $groups : null;
    }

    private function groups(UiComponentInterface $container, array $record, array &$seen, string $parent = ''): ?array
    {
        $groups = [];
        $fields = [];
        foreach ($this->ordered($container) as $component) {
            $config = (array) $component->getData('config');
            if ($component instanceof DataSource && $parent === '') {
                continue;
            }
            if ($component instanceof Fieldset) {
                if (array_diff(array_keys($config), ['label', 'sortOrder', 'level', 'collapsible', 'opened'])
                    || !$this->isText($config['label'] ?? null)
                ) {
                    return null;
                }
                $label = $parent === '' || $container->getName() === 'other_settings'
                    ? (string) $config['label'] : $parent . ' › ' . $config['label'];
                $children = $this->groups($component, $record, $seen, $label);
                if ($children === null) {
                    return null;
                }
                array_push($groups, ...$children);
                continue;
            }
            if ($parent === '') {
                return null;
            }
            if ($component instanceof ResetButton) {
                $control = $this->resetButton($component, $config);
            } else {
                $name = $config['dataScope'] ?? $component->getName();
                if (!is_string($name) || !preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $name)
                    || !array_key_exists($name, $record) || isset($seen[$name])
                ) {
                    return null;
                }
                $seen[$name] = true;
                $control = match (true) {
                    $component->getChildComponents() !== [] => $this->rules->prepare($component, $name, $record[$name]),
                    ($config['formElement'] ?? null) === 'imageUploader' => $this->images->prepare($config, $name, $record[$name]),
                    $component instanceof Field => $this->field($config, $name, $record[$name]),
                    default => null,
                };
            }
            if ($control === null) {
                return null;
            }
            $fields[] = $control;
        }
        if ($fields) {
            array_unshift($groups, ['label' => $parent, 'fields' => $fields]);
        }

        return $groups;
    }

    private function field(array $config, string $name, mixed $value): ?array
    {
        $type = $config['formElement'] ?? '';
        $component = $config['component'] ?? '';
        $validation = $config['validation'] ?? [];
        if (!is_scalar($value) || !is_string($type) || !isset(self::COMPONENTS[$type])
            || array_diff(array_keys($config), self::FIELD_CONFIG)
            || ($config['template'] ?? '') !== 'ui/form/field' || !empty($config['elementTmpl'])
            || !is_array($validation) || array_diff(array_keys(array_filter($validation)), self::VALIDATION)
            || !$this->isText($config['label'] ?? null) || !$this->isText($config['notice'] ?? '')
            || !$this->isText($config['addafter'] ?? '')
            || (!is_scalar($config['default'] ?? '') && !empty($config['showFallbackReset']))
        ) {
            return null;
        }
        $imageSize = $type === 'input' && $component === 'Magento_Catalog/component/image-size-field'
            && !empty($validation['validate-image-size-range']);
        if (!$imageSize && $component !== 'Magento_Ui/js/form/element/' . self::COMPONENTS[$type]) {
            return null;
        }
        $options = $type === 'select' ? $this->options->options($config['options'] ?? []) : [];
        if ($options === null) {
            return null;
        }
        $value = is_bool($value) ? (string) (int) $value : (string) $value;
        $default = $config['default'] ?? '';
        $default = is_bool($default) ? (string) (int) $default : (string) $default;
        $disabled = !empty($config['disabled']);
        $hidden = !($config['visible'] ?? true);
        $suffix = trim((string) ($config['addafter'] ?? ''));
        $notice = (string) ($config['notice'] ?? '');
        if ($suffix !== '') {
            $notice = trim($notice . ' ' . __('Unit: %1', $suffix));
        }

        return [
            'id' => 'design-config-' . $name,
            'name' => $name,
            'scope' => $name,
            'scopeLabel' => '',
            'label' => (string) $config['label'],
            'notice' => $notice,
            'type' => $hidden ? 'hidden' : ($type === 'input' ? 'text' : $type),
            'value' => $value,
            'options' => $options,
            'required' => !empty($config['required']) || !empty($validation['required-entry']),
            'disabled' => $disabled && !$hidden,
            'validation' => $validation,
            'omitUntouched' => false,
            'default' => !$disabled && !$hidden && !empty($config['showFallbackReset']) ? $default : null,
        ];
    }

    private function resetButton(ResetButton $component, array $config): ?array
    {
        $configs = ['dataScope', 'component', 'formElement', 'title', 'scopeLabel', 'notice', 'template',
            'actions', 'disabled', 'is_disable_inheritance'];
        $actions = $config['actions'] ?? [];
        $params = $actions[0]['params'] ?? [];
        if ($component->getName() !== 'reset_to_defaults' || $component->getChildComponents()
            || array_diff(array_keys($config), $configs) || count($actions) !== 1 || count($params) !== 1
            || ($actions[0]['actionName'] ?? null) !== 'reset' || ($actions[0]['targetName'] ?? null) !== '${ $.name }'
            || ($config['component'] ?? null) !== 'Magento_Theme/js/form/component/robots-reset-button'
            || ($config['template'] ?? null) !== 'Magento_Theme/form/button-field'
            || !$this->isText($config['title'] ?? null) || !is_string($params[0])
            || !is_string($value = json_decode($params[0], true))
        ) {
            return null;
        }

        return [
            'type' => 'robots_reset',
            'target' => 'design-config-custom_instructions',
            'value' => $value,
            'label' => (string) $config['title'],
            'notice' => (string) ($config['notice'] ?? ''),
            'disabled' => !empty($config['disabled']),
        ];
    }

    private function ordered(UiComponentInterface $component): array
    {
        $children = $component->getChildComponents();
        uasort($children, static fn (UiComponentInterface $a, UiComponentInterface $b): int =>
            (int) $a->getData('config/sortOrder') <=> (int) $b->getData('config/sortOrder'));

        return $children;
    }

    private function isText(mixed $value): bool
    {
        return is_string($value) || $value instanceof Phrase;
    }
}
