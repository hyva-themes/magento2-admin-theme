<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\Data\Form;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\View\Element\AbstractBlock;

/**
 * The script block of a custom attribute editor (customer, customer address and RMA item attributes): its
 * getAttributeInputTypes() decides, per input type (`frontend_input`), which default value field shows, which
 * validation rows show, whether the line count is on, and which input validation and filter options are listed.
 *
 * Declared per editor, because the editors' templates differ:
 * - `block` and `template`: the exact script block;
 * - `validateRows`: rows shown when the input type lists them in `validate_types`;
 * - `dateRows`: rows shown with the date default value;
 * - `lengthRows`: rows shown while an input validation is chosen;
 * - `requiredForms`: `used_in_forms` is required while the attribute is visible and required.
 * The option panel (shown for input types with `manage_options`) is the product attribute editor's own script.
 */
class AttributeInputTypesCompanion implements LegacyCompanionInterface
{
    private const DEFAULT_ROWS = ['text', 'textarea', 'date', 'yesno'];

    /**
     * @param string[] $validateRows
     * @param string[] $dateRows
     * @param string[] $lengthRows
     */
    public function __construct(
        private readonly string $block,
        private readonly string $template,
        private readonly array $validateRows = [],
        private readonly array $dateRows = [],
        private readonly array $lengthRows = [],
        private readonly bool $requiredForms = false
    ) {
    }

    public function scripts(AbstractBlock $block): array
    {
        $this->check($block);
        // The script only marks `used_in_forms` required, which the native `required` rule does.
        return $this->requiredForms ? [
            'is_visible' => ['onchange' => 'setFormsToUseInRequired()'],
            'is_required' => ['onchange' => 'setFormsToUseInRequired()'],
        ] : [];
    }

    public function apply(AbstractBlock $block, array $prepared, Form $form): array
    {
        $this->check($block);
        $types = $block->getAttributeInputTypes();
        $input = LegacyPreparedFields::find($prepared, 'frontend_input');
        if (!is_array($types) || $input === null) {
            throw $this->reject($block);
        }
        $rows = [];
        foreach ([...array_map(static fn (string $type): string => 'default_value_' . $type, self::DEFAULT_ROWS),
            'multiline_count', ...$this->validateRows, ...$this->dateRows, ...$this->lengthRows] as $id) {
            $rows[$id] = LegacyPreparedFields::find($prepared, $id);
        }
        $rows = array_filter($rows);
        $code = static fn (string $id): string => '#' . LegacyPreparedFields::id($id);

        $fieldCases = $validationCases = $filterCases = [];
        // The script fills both lists from these dictionaries for the chosen input type; the page lists all of them
        // and the `options` rules keep the type's own.
        foreach (['input_validation' => 'getValidateFiltersJson', 'input_filter' => 'getFilteTypesJson'] as $id => $method) {
            if (LegacyPreparedFields::find($prepared, $id) !== null) {
                $prepared = LegacyPreparedFields::update($prepared, $id, fn (array $field): array
                    => $this->withChoices($block, $field, $block->$method()));
            }
        }
        $validation = LegacyPreparedFields::find($prepared, 'input_validation');
        $filter = LegacyPreparedFields::find($prepared, 'input_filter');
        foreach ($types as $type => $properties) {
            if (!is_string($type) || !is_array($properties)) {
                throw $this->reject($block);
            }
            $default = $properties['default_value'] ?? false;
            $validates = (array) ($properties['validate_types'] ?? []);
            $states = [];
            foreach (array_keys($rows) as $id) {
                $show = match (true) {
                    str_starts_with($id, 'default_value_') => $default === substr($id, 14),
                    $id === 'multiline_count' => null,
                    in_array($id, $this->dateRows, true) => $default === 'date',
                    in_array($id, $this->validateRows, true) => in_array($id, $validates, true),
                    default => null,
                };
                if ($id === 'multiline_count') {
                    // Magento turns the line count off for other input types, so it is not posted.
                    $states[$code($id)] = $type === 'multiline' ? 'on' : 'off';
                } elseif ($show !== null) {
                    $states[$code($id)] = $show ? 'show' : 'hide';
                }
            }
            foreach (['validate_filters' => $validation, 'filter_types' => $filter] as $key => $field) {
                if ($field === null) {
                    continue;
                }
                $allowed = array_values(array_map('strval', (array) ($properties[$key] ?? [])));
                // Magento hides the list when the input type has none.
                $states['#' . $field['id']] = $allowed ? 'show' : 'hide';
                // A hidden list keeps its options and value, as Magento leaves them.
                if ($allowed && $key === 'validate_filters') {
                    $validationCases[$type] = $allowed;
                } elseif ($allowed) {
                    $filterCases[$type] = $allowed;
                }
            }
            $fieldCases[$type] = $states;
        }
        $prepared = LegacyPreparedFields::depend($prepared, 'fields', [
            'source' => $input['scope'], 'cases' => $fieldCases,
        ]);
        foreach ([[$validation, $validationCases], [$filter, $filterCases]] as [$field, $cases]) {
            if ($field !== null) {
                $prepared = LegacyPreparedFields::depend($prepared, 'options', [
                    'source' => $input['scope'], 'target' => $field['scope'], 'cases' => $cases,
                ]);
            }
        }
        $lengthRows = array_values(array_filter($this->lengthRows, static fn (string $id): bool => isset($rows[$id])));
        if ($lengthRows && $validation !== null) {
            // The length rows show while an input validation is chosen.
            $prepared = LegacyPreparedFields::depend($prepared, 'fields', [
                'source' => $validation['scope'],
                'cases' => ['' => array_fill_keys(array_map($code, $lengthRows), 'hide')],
                'otherwise' => array_fill_keys(array_map($code, $lengthRows), 'show'),
            ]);
        }
        if ($this->requiredForms) {
            $forms = LegacyPreparedFields::find($prepared, 'used_in_forms');
            $visible = LegacyPreparedFields::find($prepared, 'is_visible');
            $required = LegacyPreparedFields::find($prepared, 'is_required');
            if ($forms === null || $visible === null || $required === null) {
                throw $this->reject($block);
            }
            $prepared = LegacyPreparedFields::depend($prepared, 'required', [
                'target' => '#' . $forms['id'],
                'when' => [$visible['scope'] => ['1'], $required['scope'] => ['1']],
            ]);
        }
        return $prepared;
    }

    private function withChoices(AbstractBlock $block, array $field, mixed $json): array
    {
        $choices = is_string($json) ? json_decode($json, true) : null;
        if (!is_array($choices) || !isset($field['options'][0]) || (string) $field['options'][0]['value'] !== '') {
            throw $this->reject($block);
        }
        $known = array_map(static fn (array $option): string => (string) $option['value'], $field['options']);
        foreach ($choices as $value => $label) {
            if (!is_scalar($label) || in_array((string) $value, $known, true)) {
                continue;
            }
            $field['options'][] = ['value' => (string) $value, 'label' => (string) $label];
        }
        return $field;
    }

    private function check(AbstractBlock $block): void
    {
        $class = $block instanceof InterceptorInterface ? get_parent_class($block) : $block::class;
        if ($class !== $this->block || $block->getTemplate() !== $this->template) {
            throw $this->reject($block);
        }
    }

    private function reject(AbstractBlock $block): LegacyFormRejected
    {
        return new LegacyFormRejected('form.legacy.layout_companions', [
            'block' => (string) $block->getNameInLayout(),
            'class' => $block instanceof InterceptorInterface ? (string) get_parent_class($block) : $block::class,
        ]);
    }
}
