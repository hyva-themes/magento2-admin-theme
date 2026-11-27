<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Hyva\AdminCompatibility\Model\Customer\Addresses;

class CustomerAddressActions extends RowActions
{
    public const ROUTES = [
        'setDefaultBilling' => 'customer/address/defaultBillingAddress',
        'setDefaultShipping' => 'customer/address/defaultShippingAddress',
        'delete' => 'customer/address/delete',
    ];

    public function prepare(array $columns, array $rows): ?array
    {
        foreach ($rows as &$row) {
            $customer = (int) ($row['parent_id'] ?? 0);
            $id = (int) ($row['entity_id'] ?? 0);
            $actions = $row['actions'] ?? [];
            if (!$customer || !$id || !is_array($actions)
                || array_diff_key($actions, self::ROUTES + ['edit' => null])
                || ($actions['edit']['href'] ?? null) !== '#'
                || ($actions['edit']['callback'][2]['params']['entity_id'] ?? null) != $id
            ) {
                return null;
            }

            $row['actions']['edit'] = [
                'href' => $this->url->getUrl(Addresses::ROUTE, Addresses::params($customer) + [Addresses::ID => $id]),
                'label' => $actions['edit']['label'] ?? __('Edit'),
                'ariaLabel' => __('Edit address for %1 %2', $row['firstname'] ?? '', $row['lastname'] ?? ''),
                'hidden' => (bool) ($actions['edit']['hidden'] ?? false),
            ];
            foreach (self::ROUTES as $key => $route) {
                if (!isset($actions[$key])) {
                    continue;
                }
                $action = $actions[$key];
                if (($action['isAjax'] ?? null) !== true
                    || ($action['href'] ?? null) !== $this->url->getUrl($route, ['parent_id' => $customer, 'id' => $id])
                ) {
                    return null;
                }
                unset($action['isAjax']);
                $row['actions'][$key] = $action + ['post' => true, 'data' => [Addresses::MARKER => '1']];
            }
        }
        unset($row);

        return parent::prepare($columns, $rows);
    }
}
