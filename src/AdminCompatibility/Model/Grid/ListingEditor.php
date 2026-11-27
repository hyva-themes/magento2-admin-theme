<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Phrase;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\MassAction;
use Magento\Ui\Component\MassAction\Columns\Column as Selection;

class ListingEditor
{
    private const VALIDATION = ['required-entry', 'no-marginal-whitespace', 'validate-identifier', 'validate-email'];

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        protected readonly UrlInterface $urls
    ) {
    }

    public function translate(Columns $columns, array $items, array $contract): array|false|null
    {
        $editors = [];
        foreach ($columns->getChildComponents() as $column) {
            $config = (array) $column->getData('config');
            if (!empty($config['editor']) && ($config['visible'] ?? true) && empty($config['componentDisabled'])) {
                $editors[$column->getName()] = $config;
            }
        }

        $config = $columns->getData('config/editorConfig');
        if ($config === null) {
            return $editors && $columns->getData('config/component') !== 'Magento_Ui/js/grid/listing' ? false : null;
        }
        if (!is_array($config)) {
            return false;
        }
        if (empty($config['enabled'])) {
            return null;
        }

        $route = $contract['route'] ?? '';
        $url = $contract['saveUrl'] ?? ($route ? $this->urls->getUrl($route) : '');
        $resource = $contract['resource'] ?? '';
        $indexField = $config['indexField'] ?? '';
        if (!$url || !$resource || ($contract['indexField'] ?? '') !== $indexField
            || array_diff(array_keys($config), ['enabled', 'indexField', 'selectProvider', 'clientConfig'])
        ) {
            return false;
        }
        if (!$this->authorization->isAllowed($resource)) {
            return null;
        }

        $client = (array) ($config['clientConfig'] ?? []);
        if ($url !== ($client['saveUrl'] ?? null) || ($client['validateBeforeSave'] ?? true) !== false
            || array_diff(array_keys($client), ['saveUrl', 'validateBeforeSave'])
        ) {
            return false;
        }

        $fields = [];
        foreach ($editors as $name => $column) {
            if ($name === $indexField && !empty($contract['stringIndex'])
                && $column['editor'] === ['validation' => ['required-entry' => true]]
            ) {
                continue;
            }
            $field = $this->field($name, $column);
            if ($field === null || $name === $indexField) {
                return false;
            }
            $fields[$name] = $field;
        }
        if (!$fields) {
            return null;
        }

        $preserve = array_fill_keys($contract['preserve'] ?? [], true)
            + array_fill_keys($contract['preserveIfPresent'] ?? [], false);
        $rows = $this->rows(
            $items,
            $indexField,
            $fields,
            $preserve,
            !empty($contract['stringIndex'])
        );
        if ($rows === null) {
            return false;
        }

        return ['saveUrl' => $url, 'indexField' => $indexField, 'fields' => array_values($fields), 'rows' => $rows];
    }

    public function batchLabel(
        ?UiComponentInterface $massAction,
        Columns $columns,
        string $namespace,
        string $indexField
    ): string|Phrase|null {
        if (!$massAction instanceof MassAction || !in_array($massAction->getData('config/component'), [
            'Magento_Ui/js/grid/tree-massactions', 'Magento_Ui/js/grid/massactions',
        ], true) || $massAction->getData('config/componentDisabled') || $massAction->getData('config/visible') === false) {
            return null;
        }

        $provider = "$namespace.$namespace." . $columns->getName();
        $selection = $columns->getData('config/editorConfig/selectProvider');
        $hasSelection = false;
        foreach ($columns->getChildComponents() as $column) {
            if ($column instanceof Selection && $column->getData('config/indexField') === $indexField
                && !$column->getData('config/componentDisabled') && $selection === "$provider." . $column->getName()
            ) {
                $hasSelection = true;
                break;
            }
        }
        if (!$hasSelection) {
            return null;
        }

        foreach ($massAction->getConfiguration()['actions'] ?? [] as $action) {
            $label = $action['label'] ?? null;
            if (($action['type'] ?? null) === 'edit' && ($action['component'] ?? null) === 'uiComponent'
                && ($action['callback']['provider'] ?? null) === $provider . '_editor'
                && ($action['callback']['target'] ?? null) === 'editSelected'
                && empty($action['actionDisable']) && ($action['visible'] ?? true)
                && !array_diff(array_keys($action['callback']), ['provider', 'target'])
                && !array_diff(array_keys($action), ['type', 'component', 'label', 'callback', 'actionDisable', 'visible'])
                && (is_string($label) || $label instanceof Phrase)
            ) {
                return $label;
            }
        }

        return null;
    }

    private function field(string $name, array $column): ?array
    {
        $editor = is_string($column['editor']) ? ['editorType' => $column['editor']] : $column['editor'];
        if (!is_array($editor) || !preg_match('/\A[a-zA-Z0-9_]+\z/', $name)
            || !isset($column['label']) || array_diff(array_keys($editor), ['editorType', 'validation'])
        ) {
            return null;
        }
        $type = $editor['editorType'] ?? '';
        $validation = array_filter((array) ($editor['validation'] ?? []));
        $maxLength = $validation['max_text_length'] ?? null;
        unset($validation['max_text_length']);
        $allowedRules = $type === 'text' ? self::VALIDATION : ['required-entry'];
        if (!in_array($type, ['text', 'select'], true) || array_diff(array_keys($validation), $allowedRules)
            || array_filter($validation, static fn (mixed $rule): bool => $rule !== true)
        ) {
            return null;
        }
        if ($maxLength !== null) {
            $length = filter_var($maxLength, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($length === false || $type !== 'text') {
                return null;
            }
            $validation['max_text_length'] = $length;
        }

        $options = $type === 'select' ? (array) ($column['options'] ?? []) : [];
        if ($type === 'select' && (!$options || !$this->supportsOptions($options))) {
            return null;
        }

        return [
            'key' => $name,
            'label' => (string) $column['label'],
            'type' => $type,
            'required' => !empty($validation['required-entry']),
            'validation' => $validation,
            'options' => $options,
        ];
    }

    private function rows(array $items, string $indexField, array $fields, array $preserve, bool $stringIndex): ?array
    {
        $rows = [];
        foreach ($items as $item) {
            $id = $item[$indexField] ?? null;
            if ((!is_int($id) && !is_string($id)) || isset($rows[$id])
                || ($stringIndex ? $id === '' || preg_match('/[\x00-\x20\[\]]/', (string) $id)
                    : !ctype_digit((string) $id) || (int) $id <= 0)
            ) {
                return null;
            }
            $row = [$indexField => (string) $id];
            foreach ($fields as $name => $field) {
                $value = $item[$name] ?? '';
                if ($field['type'] === 'select' && is_array($value) && array_is_list($value) && count($value) <= 1) {
                    $value = $value[0] ?? '';
                }
                if (!is_scalar($value)) {
                    return null;
                }
                $row[$name] = is_bool($value) ? (string) (int) $value : (string) $value;
            }
            foreach ($preserve as $name => $required) {
                if ($required && !array_key_exists($name, $item)) {
                    return null;
                }
                $value = $item[$name] ?? null;
                if ($value !== null) {
                    if (!is_scalar($value)) {
                        return null;
                    }
                    $row[$name] = (string) $value;
                }
            }
            $rows[$id] = $row;
        }

        return $rows;
    }

    private function supportsOptions(array $options, bool $canGroup = true): bool
    {
        foreach ($options as $option) {
            if (!is_array($option) || !isset($option['label'], $option['value'])) {
                return false;
            }
            $value = $option['value'];
            if (!is_scalar($value) && (!$canGroup || !is_array($value) || !$this->supportsOptions($value, false))) {
                return false;
            }
        }

        return true;
    }
}
