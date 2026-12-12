<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\RowDelete;

use Hyva\AdminCompatibility\Model\Grid\RowMenu\RowGuardInterface;
use Magento\Backend\Model\Auth\Session;

/**
 * A user role can be deleted unless the signed-in administrator has it: Magento refuses to delete a self-assigned role.
 */
class NotOwnRole implements RowGuardInterface
{
    public function __construct(private readonly Session $session)
    {
    }

    public function allows(array $row, array $rows): bool
    {
        $user = $this->session->getUser();
        $roles = $user ? array_map('strval', (array) $user->getRoles()) : [];

        return !in_array((string) ($row['role_id'] ?? ''), $roles, true);
    }
}
