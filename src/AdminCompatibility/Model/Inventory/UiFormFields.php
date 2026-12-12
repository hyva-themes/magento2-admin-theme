<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Inventory;

use Hyva\AdminCompatibility\Model\Form\SelectInitialValue;
use Magento\Framework\Phrase;
use Magento\Framework\View\Element\UiComponent\ContextFactory;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Layout\Data\StructureFactory;
use Magento\Framework\View\LayoutFactory;
use Magento\Ui\Component\Form;
use Magento\Ui\Config\DataFactory;

class UiFormFields
{
    private const ELEMENTS = [
        'input' => 'abstract', 'textarea' => 'textarea', 'checkbox' => 'single-checkbox',
        'select' => 'select', 'multiselect' => 'multiselect', 'hidden' => 'abstract',
    ];
    private const RULES = [
        'required-entry', 'no-whitespace', 'no-marginal-whitespace', 'validate-number', 'validate-email', 'max_text_length',
    ];

    public function __construct(
        private readonly UiComponentFactory $components,
        private readonly ContextFactory $contexts,
        private readonly LayoutFactory $layouts,
        private readonly StructureFactory $structures,
        private readonly DataFactory $config
    ) {
    }

    public function create(string $namespace): ?Form
    {
        $form = $this->components->create($namespace, null, [
            'context' => $this->contexts->create(['namespace' => $namespace, 'pageLayout' => $this->layouts->create()]),
            'structure' => $this->structures->create(),
        ]);

        return $form instanceof Form ? $form : null;
    }

    public function config(string $namespace): array
    {
        return $this->config->create(['componentName' => $namespace])->get($namespace);
    }

    public function translate(array $config, array $record, string $group): ?array
    {
        $element = $config['formElement'] ?? '';
        $scope = $config['dataScope'] ?? null;
        $rules = $config['validation'] ?? [];
        $component = $config['component'] ?? '';
        $notice = $config['notice'] ?? $config['tooltip']['description'] ?? '';
        $label = $config['label'] ?? '';
        if (!is_string($element) || !isset(self::ELEMENTS[$element])
            || !is_string($scope) || !preg_match('/\A[a-zA-Z][a-zA-Z0-9_]*(?:\.[a-zA-Z][a-zA-Z0-9_]*)*\z/', $scope)
            || !preg_match('/\A[a-zA-Z][a-zA-Z0-9_]*\z/', $group)
            || !in_array($component, ['', 'Magento_Ui/js/form/element/' . self::ELEMENTS[$element]], true)
            || !$this->isText($label) || !$this->isText($notice) || !is_array($rules)
            || array_diff(array_keys($rules), self::RULES)
            || array_filter(array_intersect_key($config, array_flip([
                'imports', 'links', 'listens', 'exports', 'service', 'switcherConfig', 'customEntry', 'filterBy',
            ])))
        ) {
            return null;
        }

        $template = $config['elementTmpl'] ?? null;
        $stockTemplate = 'ui/form/element/' . match ($element) {
            'input', 'checkbox' => $element,
            default => self::ELEMENTS[$element],
        };
        if ($template !== null && $template !== $stockTemplate
            && !($element === 'checkbox' && $template === 'ui/form/element/single-checkbox')
        ) {
            return null;
        }

        $parts = explode('.', $scope);
        $value = $record;
        foreach ($parts as $part) {
            $value = is_array($value) ? ($value[$part] ?? null) : null;
        }
        $value ??= $config['default'] ?? '';
        $map = $config['valueMap'] ?? [];
        $options = $config['options'] ?? [];
        if (($element !== 'multiselect' && !is_scalar($value))
            || ($element === 'multiselect' && !is_scalar($value)
                && (!is_array($value) || array_filter($value, static fn ($option) => !is_scalar($option))))
            || ($element === 'checkbox' && (!is_array($map) || !is_scalar($map['true'] ?? null)
                || !is_scalar($map['false'] ?? null)))
            || !is_array($options)
        ) {
            return null;
        }
        if ($element === 'select') {
            // Magento's select without a caption shows its first option for a missing value, and the form posts it.
            $value = SelectInitialValue::resolve($value, $config, $options);
        }

        return [
            'id' => 'inventory-' . $group . '-' . implode('-', $parts),
            'name' => $group . '[' . implode('][', $parts) . ']',
            'scope' => $scope,
            'scopeLabel' => '',
            'type' => !empty($rules['validate-email']) ? 'email' : $element,
            'label' => (string) $label,
            'notice' => (string) $notice,
            'value' => is_bool($value) ? (string) (int) $value : $value,
            'validation' => $rules,
            'required' => !empty($rules['required-entry']),
            'disabled' => !empty($config['disabled']),
            'omitUntouched' => false,
            'options' => $options,
            'valueMap' => $map,
        ];
    }

    private function isText(mixed $value): bool
    {
        return is_string($value) || $value instanceof Phrase;
    }
}
