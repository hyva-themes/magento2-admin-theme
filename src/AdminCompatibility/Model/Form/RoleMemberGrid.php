<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\User\Block\Role\Grid\User;

class RoleMemberGrid
{
    public const PAGE_SIZE = 20;

    public const COLUMNS = [
        'in_role_users', 'role_user_id', 'role_user_username', 'role_user_firstname',
        'role_user_lastname', 'role_user_email', 'role_user_is_active',
    ];

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared role member grid projection.
    public static function supports(mixed $grid): bool
    {
        return $grid instanceof User && in_array($grid::class, [User::class, User::class . '\\Interceptor'], true)
            && array_keys($grid->getColumnSet()->getColumns()) === self::COLUMNS
            && $grid->getCollection();
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared role member grid projection.
    public static function project(User $grid, array $assigned, array $selected): array
    {
        $collection = $grid->getCollection();
        $rows = [];
        foreach ($collection as $user) {
            $id = (int) $user->getId();
            $rows[] = [
                'id' => $id,
                'name' => trim($user->getFirstname() . ' ' . $user->getLastname()),
                'username' => (string) $user->getUsername(),
                'email' => (string) $user->getEmail(),
                'active' => (bool) $user->getIsActive(),
                'selected' => isset($selected[$id]),
                'assigned' => isset($assigned[$id]),
            ];
        }

        return [
            'rows' => $rows,
            'page' => (int) $collection->getCurPage(),
            'pages' => max(1, (int) $collection->getLastPageNumber()),
            'total' => (int) $collection->getSize(),
            'url' => $grid->getGridUrl(),
        ];
    }
}
