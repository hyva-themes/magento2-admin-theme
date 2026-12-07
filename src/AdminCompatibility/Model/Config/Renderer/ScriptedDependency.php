<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Magento\Framework\Data\Form\Element\AbstractElement;

/**
 * Adds a dependency that a module applies with its own script instead of `<depends>` in system.xml.
 *
 * Rules are keyed by configuration path and name a field of the same group, the values that show this field, and
 * whether the values hide it instead. A rule is skipped when that field is not offered at the current scope, which
 * matches the original script. Like the original script, the rule only hides the row: its value is still submitted.
 */
class ScriptedDependency implements FieldRendererInterface
{
    public function __construct(
        private readonly Control $control,
        private readonly array $rules = []
    ) {
    }

    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        $configuration = (array) $element->getFieldConfig();
        $fieldId = (string) ($configuration['id'] ?? '');
        $rules = $this->rules[ltrim(($configuration['path'] ?? '') . '/' . $fieldId, '/')] ?? null;
        if (!is_array($rules) || $fieldId === '' || !str_ends_with($field['id'], '_' . $fieldId)) {
            return null;
        }

        // A row that system.xml also hides keeps the standard behaviour and is not submitted while hidden.
        $postWhenHidden = !$field['depends'];
        $prefix = substr($field['id'], 0, -strlen($fieldId));
        foreach ($rules as $rule) {
            $source = $prefix . ($rule['field'] ?? '');
            if (!isset($rule['field'], $rule['values']) || !is_array($rule['values'])) {
                return null;
            }
            if ($form->getForm()->getElement($source)) {
                $field['depends'][] = [
                    'id' => $source,
                    'values' => array_map('strval', $rule['values']),
                    'negative' => (bool) ($rule['negative'] ?? false),
                ];
            }
        }

        $field['postWhenHidden'] = $postWhenHidden;

        return $this->control->translate($element, $form, $field);
    }
}
