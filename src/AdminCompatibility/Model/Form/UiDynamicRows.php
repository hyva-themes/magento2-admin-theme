<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\Phrase;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Container;
use Magento\Ui\Component\Form\Element\ActionDelete;
use Magento\Ui\Component\Form\Field;

class UiDynamicRows
{
    public function translate(UiComponentInterface $component, ?array $record, string $prefix): ?array
    {
        $name = $component->getName();
        $config = $component->getConfiguration();
        $recordName = $config['recordTemplate'] ?? 'record';
        $deleteKey = $config['deleteProperty'] ?? 'delete';
        $identity = $config['identificationProperty'] ?? 'record_id';
        $children = $component->getChildComponents();
        $dnd = $config['dndConfig'] ?? [];
        if (!$this->isCore($component, Container::class) || !$this->isName($name) || !$this->isName($recordName)
            || !$this->isName($deleteKey) || !$this->isName($identity) || in_array($deleteKey, [$identity, 'record_id'], true)
            || ($config['componentType'] ?? null) !== 'dynamicRows'
            || ($config['component'] ?? null) !== 'Magento_Ui/js/dynamic-rows/dynamic-rows'
            || ($config['template'] ?? null) !== 'ui/dynamic-rows/templates/default'
            || ($config['dataScope'] ?? '') !== ''
            || ($config['deleteValue'] ?? true) !== true || ($config['addButton'] ?? true) !== true
            || !empty($config['defaultRecord']) || !empty($config['collapsibleHeader']) || !empty($config['disabled'])
            || ($config['visible'] ?? true) !== true || !is_array($dnd) || array_diff(array_keys($dnd), ['enabled'])
            || !is_bool($dnd['enabled'] ?? true) || count($children) !== 1 || !isset($children[$recordName])
            || $component->getData('js_config')
            || array_diff(array_keys($config), [
                'component', 'componentType', 'template', 'dataScope', 'recordTemplate', 'deleteProperty',
                'identificationProperty', 'deleteValue', 'addButton', 'addButtonLabel', 'defaultRecord', 'label', 'notice',
                'visible', 'disabled', 'dndConfig', 'columnsHeader', 'collapsibleHeader', 'additionalClasses', 'sortOrder',
            ])
        ) {
            return null;
        }
        $row = $children[$recordName];
        $rowConfig = $row->getConfiguration();
        if (!$this->isCore($row, Container::class) || $row->getData('js_config')
            || ($rowConfig['component'] ?? null) !== 'Magento_Ui/js/dynamic-rows/record'
            || ($rowConfig['componentType'] ?? null) !== 'container'
            || ($rowConfig['isTemplate'] ?? false) !== true || ($rowConfig['is_collection'] ?? false) !== true
            || array_diff(array_keys($rowConfig), ['component', 'componentType', 'isTemplate', 'is_collection', 'sortOrder'])
        ) {
            return null;
        }
        $title = $this->text($config['label'] ?? '');
        $notice = $this->text($config['notice'] ?? '');
        $add = $this->text($config['addButtonLabel'] ?? __('Add'));
        if (!$title || $notice === null || !$add) {
            return null;
        }

        $controls = $row->getChildComponents();
        uasort($controls, static fn (UiComponentInterface $a, UiComponentInterface $b): int =>
            (int) $a->getData('config/sortOrder') <=> (int) $b->getData('config/sortOrder')
        );
        $columns = [];
        $remove = null;
        foreach ($controls as $control) {
            if ($this->isCore($control, ActionDelete::class)) {
                $remove = $remove === null ? $this->deleteLabel($control) : null;
                if ($remove === null) {
                    return null;
                }
                continue;
            }
            $column = $this->column($control);
            if ($column === null || isset($columns[$column['name']])
                || in_array($column['name'], [$deleteKey, $identity, 'record_id', 'position'], true)
            ) {
                return null;
            }
            $columns[$column['name']] = $column;
        }
        if (!$columns || !$remove) {
            return null;
        }

        $data = $record[$name] ?? [];
        if (!is_array($data) || !array_is_list($data)) {
            return null;
        }
        $rows = [];
        $inputs = 0;
        $metadata = [$deleteKey => true, $identity => true, 'record_id' => true];
        foreach ($data as $index => $values) {
            if (!is_array($values) || array_diff_key($values, $metadata, $columns)) {
                return null;
            }
            $removed = ($values[$deleteKey] ?? false) === true;
            $rowIdentity = $values['record_id'] ?? $index;
            if (!is_int($rowIdentity) && !is_string($rowIdentity)) {
                return null;
            }
            if (!$removed) {
                $values['record_id'] = $rowIdentity;
            }
            foreach ($values as $key => $value) {
                if (!is_scalar($value)) {
                    return null;
                }
                $values[$key] = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
            }
            $rows[] = ['values' => $values, 'removed' => $removed];
            $inputs += $removed ? count($values) : count($columns) + count(array_intersect_key($values, $metadata));
        }
        $limit = (int) ini_get('max_input_vars');
        if ($limit >= 0 && $inputs >= $limit) {
            return null;
        }

        return [
            'type' => 'dynamic_rows',
            'name' => $name,
            'id' => $prefix . '-' . $name,
            'label' => $title,
            'notice' => $notice,
            'add' => $add,
            'remove' => $remove,
            'columns' => $columns,
            'rows' => $rows,
            'reorder' => $dnd['enabled'] ?? true,
            'inputLimit' => $limit,
        ];
    }

    private function column(UiComponentInterface $control): ?array
    {
        $config = $control->getConfiguration();
        $name = $config['dataScope'] ?? $control->getName();
        $label = $this->text($config['label'] ?? '');
        $default = $config['default'] ?? '';
        $validation = $config['validation'] ?? [];
        if (!$this->isCore($control, Field::class) || $control->getChildComponents()
            || !in_array($control->getData('js_config') ?? [], [[], ['extends' => 'input']], true)
            || !$this->isName($name) || !$label || !is_string($default)
            || ($config['formElement'] ?? '') !== 'input'
            || ($config['component'] ?? '') !== 'Magento_Ui/js/form/element/abstract'
            || ($config['template'] ?? '') !== 'ui/form/field'
            || ($config['dataType'] ?? 'text') !== 'text'
            || !in_array($config['elementTmpl'] ?? '', ['', 'ui/form/element/input'], true)
            || !is_array($validation) || array_diff(array_keys($validation), ['required-entry', 'validate-url'])
            || array_diff(array_keys($config), [
                'dataScope', 'component', 'template', 'elementTmpl', 'formElement', 'label', 'dataType',
                'default', 'validation', 'sortOrder', 'fit',
            ])
        ) {
            return null;
        }

        return [
            'name' => $name,
            'label' => $label,
            'default' => $default,
            'required' => !empty($validation['required-entry']),
            'url' => !empty($validation['validate-url']),
        ];
    }

    private function deleteLabel(UiComponentInterface $control): ?string
    {
        $config = $control->getConfiguration();
        if ($control->getChildComponents() || $control->getData('js_config')
            || ($config['component'] ?? '') !== 'Magento_Ui/js/dynamic-rows/action-delete'
            || ($config['template'] ?? '') !== 'ui/dynamic-rows/cells/action-delete'
            || ($config['componentType'] ?? 'actionDelete') !== 'actionDelete'
            || array_diff(array_keys($config), ['component', 'template', 'componentType', 'label', 'sortOrder', 'dataType'])
        ) {
            return null;
        }
        return $this->text($config['label'] ?? __('Delete'));
    }

    private function isCore(UiComponentInterface $component, string $class): bool
    {
        return ($component instanceof InterceptorInterface ? get_parent_class($component) : $component::class) === $class;
    }

    private function isName(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[a-zA-Z][a-zA-Z0-9_]*\z/', $value) === 1;
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) || $value instanceof Phrase ? (string) $value : null;
    }
}
