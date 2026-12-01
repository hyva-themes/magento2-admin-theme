<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model;

use Magento\Authorization\Model\Role;
use Magento\Authorization\Model\RoleFactory;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\User\Model\User;

class CurrentAdminRole implements ResetAfterRequestInterface
{
    private array $roles = [];

    public function __construct(private readonly RoleFactory $factory)
    {
    }

    public function get(User $user): ?Role
    {
        $userId = (int) $user->getId();
        if (!array_key_exists($userId, $this->roles)) {
            // Magento's session user can retain an old role when another session consumes reload_acl_flag.
            $id = (int) ($user->getRoles()[0] ?? 0);
            $role = $id ? $this->factory->create()->load($id) : null;
            $this->roles[$userId] = $role && (int) $role->getId() === $id ? $role : null;
        }
        return $this->roles[$userId];
    }

    public function _resetState(): void
    {
        $this->roles = [];
    }
}
