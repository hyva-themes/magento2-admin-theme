<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;

class UiSwitchers
{
    private const EFFECTS = ['show' => 'visible', 'hide' => 'visible', 'enable' => 'enabled', 'disable' => 'enabled'];

    public function translate(UiComponentInterface $form, callable $unsupported): ?array
    {
        $fields = [];
        $root = $form->getName() . '.' . $form->getName();
        foreach ($form->getChildComponents() as $group) {
            if (!$group instanceof Fieldset) {
                continue;
            }
            foreach ($group->getChildComponents() as $field) {
                if ($field instanceof Field) {
                    $path = $root . '.' . $group->getName() . '.' . $field->getName();
                    $fields[$path] = $field;
                }
            }
        }

        $sources = $targets = $bindings = [];
        $owners = [];
        foreach ($fields as $path => $field) {
            $config = $field->getData('config/switcherConfig');
            if (!$config) {
                continue;
            }
            $source = $this->scope($field);
            $element = $field->getData('config/formElement');
            if ($source === null || !is_array($config) || ($config['enabled'] ?? null) !== true
                || array_diff(array_keys($config), ['enabled', 'rules'])
                || !is_array($config['rules'] ?? null) || !$config['rules']
                || !in_array($element, ['select', 'checkbox'], true)
            ) {
                return $unsupported($field);
            }

            $map = $element === 'checkbox' ? $this->valueMap($field) : null;
            if ($element === 'checkbox' && $map === null) {
                return $unsupported($field);
            }
            $rules = [];
            foreach ($config['rules'] as $rule) {
                if (!is_array($rule) || array_diff(array_keys($rule), ['value', 'actions'])
                    || !is_scalar($rule['value'] ?? null) || !is_array($rule['actions'] ?? null) || !$rule['actions']
                ) {
                    return $unsupported($field);
                }
                $actions = [];
                foreach ($rule['actions'] as $action) {
                    $target = is_array($action) && is_string($action['target'] ?? null)
                        ? ($fields[$action['target']] ?? null) : null;
                    $method = is_array($action) && is_string($action['callback'] ?? null) ? $action['callback'] : '';
                    $effect = self::EFFECTS[$method] ?? null;
                    $scope = $target ? $this->scope($target) : null;
                    $targetElement = $target?->getData('config/formElement');
                    if ($target === null || $scope === null || $effect === null || $target === $field
                        || array_diff(array_keys($action), ['target', 'callback', 'params'])
                        || ($action['params'] ?? []) !== []
                        || !in_array($targetElement, ['input', 'textarea', 'select', 'checkbox'], true)
                        || ($targetElement === 'checkbox' && $this->valueMap($target) === null)
                    ) {
                        return $unsupported($field);
                    }
                    $id = spl_object_id($target);
                    if (($owners[$id][$effect] ?? $path) !== $path) {
                        return $unsupported($field);
                    }
                    $owners[$id][$effect] = $path;
                    $targets[$id][$effect] = true;
                    $actions[] = [$scope, $method];
                }
                $rules[] = ['value' => $rule['value'], 'actions' => $actions];
            }
            $sources[spl_object_id($field)] = true;
            $bindings[$source] = ['valueMap' => $map, 'rules' => $rules];
        }

        return ['sources' => $sources, 'targets' => $targets, 'bindings' => $bindings];
    }

    private function scope(Field $field): ?string
    {
        $scope = $field->getData('config/dataScope') ?? $field->getName();
        return is_string($scope) && preg_match('/\A[a-zA-Z][a-zA-Z0-9_]*\z/', $scope) ? $scope : null;
    }

    private function valueMap(Field $field): ?array
    {
        $map = $field->getData('config/valueMap');
        if (!is_array($map) || count($map) !== 2 || !is_scalar($map['true'] ?? null)
            || !is_scalar($map['false'] ?? null) || $map['true'] == $map['false']
        ) {
            return null;
        }
        return $map;
    }
}
