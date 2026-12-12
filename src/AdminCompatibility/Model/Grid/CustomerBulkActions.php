<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Hyva\AdminFoundation\Model\Value;
use Magento\Customer\Ui\Component\MassAction\Group\Options;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\MassAction;

/**
 * Bulk actions of the customer listing; \$actions lists action => route and resource, assign_to_group included.
 */
class CustomerBulkActions extends UiBulkActions
{
    private const ASSIGN = 'assign_to_group';

    public function ownsAction(string $namespace, string $name, array $contract): bool
    {
        return isset($this->actions[$name]);
    }

    public function translate(?UiComponentInterface $component, Columns $columns, string $namespace, array $contract): ?array
    {
        $id = $contract['id'];
        if ($component === null || $component->getData('config/componentDisabled') || $component->getData('config/visible') === false) {
            return [];
        }
        if (!$component instanceof MassAction || !$this->supports($component, $columns, $id)) {
            return null;
        }

        $fields = ListingInput::postFields($component, $namespace);
        $actions = [];
        foreach ($component->getConfiguration()['actions'] ?? [] as $config) {
            $name = $config['type'] ?? '';
            $resource = $this->actions[$name]['resource'] ?? null;
            if (!empty($config['actionDisable']) || !($config['visible'] ?? true)
                || ($resource && !$this->authorization->isAllowed($resource))
            ) {
                continue;
            }
            if (!$resource || ($config['component'] ?? null) !== 'uiComponent' || !Value::isText($config['label'] ?? null)) {
                return null;
            }
            $action = $name === self::ASSIGN ? $this->assignGroup($config) : $this->prepareAction($name, $config);
            if (!$action) {
                return null;
            }
            $actions[$name] = $action + ['label' => $config['label'], 'fields' => $fields];
        }

        return $actions ? self::selection($id, $actions, $fields) : [];
    }

    private function prepareAction(string $name, array $config): ?array
    {
        $route = $this->actions[$name]['route'] ?? null;
        if (!$route || ($config['url'] ?? null) !== $this->urls->getUrl($route)
            || array_diff_key($config, array_flip(['type', 'url', 'label', 'confirm', 'actionDisable', 'visible', 'component']))
        ) {
            return null;
        }

        $message = $config['confirm']['message'] ?? ($name === 'subscribe' ? __('Subscribe the selected customers to the newsletter?') : null);

        return Value::isText($message) ? ['url' => $config['url'], 'message' => $message, 'option' => []] : null;
    }

    private function assignGroup(array $config): ?array
    {
        if (array_diff_key($config, array_flip(['type', 'actions', 'label', 'actionDisable', 'visible', 'component']))
        ) {
            return null;
        }

        $groups = $config['actions'] ?? null;
        if ($groups instanceof Options) {
            $groups = $groups->jsonSerialize();
        }
        if (!is_array($groups) || !$groups) {
            return null;
        }

        $options = [];
        $message = null;
        foreach ($groups as $group) {
            if (!is_array($group) || !is_string($group['type'] ?? null)
                || !preg_match('/\Acustomer_group_([1-9]\d*)\z/', $group['type'], $match)
                || ($group['url'] ?? null) !== $this->urls->getUrl($this->actions[self::ASSIGN]['route'], ['group' => $match[1]])
                || !Value::isText($group['label'] ?? null) || !Value::isText($group['confirm']['message'] ?? null)
                || array_diff_key($group, array_flip(['type', 'url', 'label', 'confirm', '__disableTmpl']))
                || isset($options[$match[1]])
            ) {
                return null;
            }

            $confirmation = (string) $group['confirm']['message'];
            $message ??= $confirmation;
            if ($message !== $confirmation) {
                return null;
            }
            $options[$match[1]] = ['value' => $match[1], 'label' => (string) $group['label']];
        }

        return [
            'url' => $this->urls->getUrl($this->actions[self::ASSIGN]['route']),
            'message' => $message,
            'option' => [
                'label' => (string) __('Customer group'),
                'name' => 'group',
                'values' => array_values($options),
            ],
        ];
    }
}
