<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Customer\Controller\Adminhtml\Index as Customer;
use Magento\Customer\Ui\Component\MassAction\Group\Options;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\MassAction;

class CustomerBulkActions extends UiBulkActions
{
    private const ASSIGN_ROUTE = 'customer/index/massAssignGroup';

    private const ACTIONS = [
        'delete' => ['customer/index/massDelete', Customer\MassDelete::ADMIN_RESOURCE],
        'subscribe' => ['customer/index/massSubscribe', Customer\MassSubscribe::ADMIN_RESOURCE],
        'unsubscribe' => ['customer/index/massUnsubscribe', Customer\MassUnsubscribe::ADMIN_RESOURCE],
    ];

    public function ownsAction(string $namespace, string $name, array $contract): bool
    {
        return isset(self::ACTIONS[$name]) || $name === 'assign_to_group';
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
            $resource = $name === 'assign_to_group' ? Customer\MassAssignGroup::ADMIN_RESOURCE : (self::ACTIONS[$name][1] ?? null);
            if (!empty($config['actionDisable']) || !($config['visible'] ?? true)
                || ($resource && !$this->authorization->isAllowed($resource))
            ) {
                continue;
            }
            if (!$resource || ($config['component'] ?? null) !== 'uiComponent' || !$this->isText($config['label'] ?? null)) {
                return null;
            }
            $action = $name === 'assign_to_group' ? $this->assignGroup($config) : $this->prepareAction($name, $config);
            if (!$action) {
                return null;
            }
            $actions[$name] = $action + ['label' => $config['label'], 'fields' => $fields];
        }

        return $actions ? self::selection($id, $actions, $fields) : [];
    }

    private function prepareAction(string $name, array $config): ?array
    {
        $definition = self::ACTIONS[$name] ?? null;
        if (!$definition || ($config['url'] ?? null) !== $this->urls->getUrl($definition[0])
            || array_diff_key($config, array_flip(['type', 'url', 'label', 'confirm', 'actionDisable', 'visible', 'component']))
        ) {
            return null;
        }

        $message = $config['confirm']['message'] ?? ($name === 'subscribe' ? __('Subscribe the selected customers to the newsletter?') : null);

        return $this->isText($message) ? ['url' => $config['url'], 'message' => $message, 'option' => []] : null;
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
                || ($group['url'] ?? null) !== $this->urls->getUrl(self::ASSIGN_ROUTE, ['group' => $match[1]])
                || !$this->isText($group['label'] ?? null) || !$this->isText($group['confirm']['message'] ?? null)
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
            'url' => $this->urls->getUrl(self::ASSIGN_ROUTE),
            'message' => $message,
            'option' => [
                'label' => (string) __('Customer group'),
                'name' => 'group',
                'values' => array_values($options),
            ],
        ];
    }
}
