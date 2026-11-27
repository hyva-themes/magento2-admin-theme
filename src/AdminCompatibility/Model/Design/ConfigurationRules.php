<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Design;

use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Container;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Element\ActionDelete;

class ConfigurationRules
{
    public function __construct(private readonly LegacyFields $options)
    {
    }

    public function prepare(UiComponentInterface $component, string $name, mixed $value): ?array
    {
        $config = (array) $component->getData('config');
        $record = $component->getChildComponents()['record'] ?? null;
        $fields = $record?->getChildComponents() ?? [];
        $search = (array) ($fields['search_string'] ?? null)?->getData('config');
        $theme = (array) ($fields['theme'] ?? null)?->getData('config');
        $remove = (array) ($fields['actionDelete'] ?? null)?->getData('config');
        if ($name !== 'theme_ua_regexp' || !$component instanceof Container || !$record instanceof Container
            || count($component->getChildComponents()) !== 1 || count($fields) !== 3
            || array_diff(array_keys($config), ['component', 'template', 'fallbackResetTpl', 'componentType', 'recordTemplate',
                'deleteButtonLabel', 'addButtonLabel', 'deleteProperty', 'dndConfig', 'default', 'showFallbackReset'])
            || ($config['component'] ?? '') !== 'Magento_Ui/js/dynamic-rows/dynamic-rows'
            || ($config['template'] ?? '') !== 'Magento_Backend/dynamic-rows/grid'
            || ($config['recordTemplate'] ?? '') !== 'record' || ($config['deleteProperty'] ?? null) !== false
            || ($config['dndConfig'] ?? null) !== ['enabled' => false]
            || ($record->getData('config/component') ?? '') !== 'Magento_Ui/js/dynamic-rows/record'
            || !$this->matchesField($fields['search_string'] ?? null, $search, 'search', 'input', 'abstract')
            || !$this->matchesField($fields['theme'] ?? null, $theme, 'value', 'select', 'select')
            || !($fields['actionDelete'] ?? null) instanceof ActionDelete
            || ($remove['template'] ?? '') !== 'Magento_Backend/dynamic-rows/cells/action-delete'
        ) {
            return null;
        }

        $options = $this->options->options($theme['options'] ?? []);
        $rows = $this->rows($value);
        $default = $this->rows($config['default'] ?? []);
        if ($options === null || $rows === null || $default === null) {
            return null;
        }

        return [
            'type' => 'user_agent_rules',
            'name' => $name,
            'rows' => $rows,
            'default' => !empty($config['showFallbackReset']) ? $default : null,
            'addLabel' => (string) ($config['addButtonLabel'] ?? __('Add New User Agent Rule')),
            'removeLabel' => (string) ($config['deleteButtonLabel'] ?? __('Remove')),
            'searchLabel' => (string) ($search['label'] ?? __('Search String')),
            'themeLabel' => (string) ($theme['label'] ?? __('Theme Name')),
            'options' => $options,
        ];
    }

    private function matchesField(mixed $component, array $config, string $scope, string $type, string $script): bool
    {
        return $component instanceof Field && !$component->getChildComponents()
            && !array_diff(array_keys($config), ['dataScope', 'component', 'template', 'formElement', 'showFallbackReset',
                'label', 'dataType', 'validation', 'fit', 'options', 'sortOrder'])
            && ($config['dataScope'] ?? '') === $scope && ($config['formElement'] ?? '') === $type
            && ($config['component'] ?? '') === 'Magento_Ui/js/form/element/' . $script
            && ($config['template'] ?? '') === 'ui/form/field'
            && ($config['validation'] ?? []) === ['required-entry' => true];
    }

    public function rows(mixed $rows): ?array
    {
        if (!is_array($rows)) {
            return null;
        }
        $values = [];
        foreach ($rows as $row) {
            if (!is_array($row) || array_diff(array_keys($row), ['search', 'value', 'regexp', 'record_id'])
                || !is_string($row['search'] ?? null) || !is_scalar($row['value'] ?? null)
                || (isset($row['regexp']) && !is_string($row['regexp']))
            ) {
                return null;
            }
            $values[] = ['search' => $row['search'], 'value' => (string) $row['value']]
                + array_intersect_key($row, ['regexp' => true]);
        }

        return $values;
    }
}
