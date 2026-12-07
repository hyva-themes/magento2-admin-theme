<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model;

use Hyva\AdminShell\Model\CurrentAdminRole;
use Hyva\AdvancedAdminPermissionsScope\Model\AdminScopeResolver;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;

class AdminStoreScope
{
    public function __construct(
        private readonly Manager $modules,
        private readonly Session $session,
        private readonly ObjectManagerInterface $objects,
        private readonly CurrentAdminRole $roles
    ) {
    }

    /** @return int[]|null Null means unrestricted. */
    public function storeIds(): ?array
    {
        $ids = null;
        if ($this->modules->isEnabled('Magento_AdminGws')) {
            $user = $this->session->getUser();
            $role = $user ? $this->roles->get($user) : null;
            // Core ACL checks use the session role. Never combine that role with another assignment's stores.
            if (!$role || (int) $role->getId() !== (int) $user->getAclRole() || !$role->getGwsDataIsset()) {
                return [];
            }
            if (!$role->getGwsIsAll()) {
                $stores = $role->getGwsStores();
                $ids = is_array($stores) ? array_map('intval', $stores) : [];
            }
        }
        if ($this->modules->isEnabled('Hyva_AdvancedAdminPermissionsScope')) {
            $scope = $this->objects->get(AdminScopeResolver::class)->getAllowedScopes();
            if ($scope->isRestricted()) {
                $allowed = $scope->getStoreIds();
                $ids = $ids === null ? $allowed : array_values(array_intersect($ids, $allowed));
            }
        }

        return $ids;
    }
}
