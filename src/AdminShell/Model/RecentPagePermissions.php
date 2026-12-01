<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model;

use Hyva\AdvancedAdminPermissions\Model\Authorization\RoleSetPool;
use Hyva\AdvancedAdminPermissions\Model\RestrictiveRoleRegistry;
use Hyva\AdvancedAdminPermissionsScope\Model\AdminScopeResolver;
use Magento\Authorization\Model\Role;
use Magento\Framework\Acl\Data\CacheInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\User\Model\User;
use Psr\Log\LoggerInterface;

class RecentPagePermissions
{
    public function __construct(
        private readonly Manager $modules,
        private readonly CurrentAdminRole $currentRole,
        private readonly ResourceConnection $resource,
        private readonly CacheInterface $aclCache,
        private readonly ObjectManagerInterface $objects,
        private readonly LoggerInterface $logger
    ) {
    }

    public function fingerprint(User $user): ?string
    {
        try {
            $permissions = [(int) $user->getId()];
            $primary = null;
            if ($this->modules->isEnabled('Magento_AdminGws')) {
                $primary = $this->currentRole->get($user);
                $sessionRole = $user->getRole();
                if (!$primary || !$primary->getGwsDataIsset() || !$sessionRole->getGwsDataIsset()
                    || (int) $primary->getId() !== (int) $sessionRole->getId()
                    || $this->commerceScopes($primary) !== $this->commerceScopes($sessionRole)
                ) {
                    return null;
                }
                $permissions[] = $this->commerceScopes($primary);
            }
            if ($this->modules->isEnabled('Hyva_AdvancedAdminPermissionsScope')) {
                $scope = $this->objects->get(AdminScopeResolver::class)->getAllowedScopes();
                $permissions[] = [$scope->isRestricted(), $this->ids($scope->getWebsiteIds()), $this->ids($scope->getStoreIds())];
            }
            if ($this->modules->isEnabled('Hyva_AdvancedAdminPermissions')) {
                $roles = $this->objects->get(RoleSetPool::class)->getRoleSet();
                if (!$roles) {
                    return null;
                }
                $negative = $this->objects->get(RestrictiveRoleRegistry::class)->getRestrictiveRoleIds();
                $denies = $this->ids(array_intersect($roles->getHeldRoleIds(), $negative));
                $grants = $this->ids($roles->getGrantingRoleIds($denies));
            } else {
                $roleId = (int) ($primary?->getId() ?? $user->getRoles()[0] ?? 0);
                if ($roleId !== (int) $user->getAclRole()) {
                    return null;
                }
                $grants = $roleId ? [$roleId] : [];
                $denies = [];
            }
            if (!$grants) {
                return null;
            }
            $permissions[] = [$grants, $denies];
            $permissions[] = $this->rules([...$grants, ...$denies]);
            return hash('sha256', json_encode($permissions, JSON_THROW_ON_ERROR));
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot determine permissions for recent admin pages.', ['exception' => $error]);
            return null;
        }
    }

    private function rules(array $roleIds): string
    {
        $db = $this->resource->getConnection();
        $roles = $this->resource->getTableName('authorization_role');
        $rules = $this->resource->getTableName('authorization_rule');
        $revisions = $parents = [];
        do {
            $rows = $db->fetchAll($db->select()->from(['r' => $roles], ['role_id', 'parent_id'])
                ->joinLeft(['p' => $rules], 'p.role_id = r.role_id', ['revision' => 'MAX(p.rule_id)'])
                ->where('r.role_id IN (?)', $roleIds)->group(['r.role_id', 'r.parent_id']));
            if (count($rows) !== count($roleIds)) {
                throw new \UnexpectedValueException('Admin role no longer exists.');
            }
            foreach ($rows as $row) {
                $id = (int) $row['role_id'];
                $parents[$id] = (int) $row['parent_id'];
                $revisions[$id] = (int) $row['revision'];
            }
            $roleIds = array_diff(array_unique(array_filter($parents)), array_keys($parents));
        } while ($roleIds);
        ksort($parents);
        ksort($revisions);

        // Magento replaces the rule rows on save. Key the digest by revision so overlapping requests cannot revive an old grant.
        $key = 'hyva_admin_recent_acl_' . hash('sha256', json_encode([$parents, $revisions], JSON_THROW_ON_ERROR));
        $digest = $this->aclCache->load($key);
        if (is_string($digest) && strlen($digest) === 64) {
            return $digest;
        }
        $rows = $db->fetchAll($db->select()->from($rules, ['role_id', 'resource_id', 'privileges', 'permission'])
            ->where('role_id IN (?)', array_keys($parents))->order(['role_id', 'resource_id', 'privileges', 'permission']));
        $digest = hash('sha256', json_encode([$parents, $rows], JSON_THROW_ON_ERROR));
        $this->aclCache->save($digest, $key);
        return $digest;
    }

    private function commerceScopes(Role $role): array
    {
        return [(bool) $role->getGwsIsAll(), $this->ids($role->getGwsWebsites()),
            $this->ids($role->getGwsStoreGroups()), $this->ids($role->getGwsStores())];
    }

    private function ids(array $ids): array
    {
        $ids = array_unique(array_map('intval', $ids));
        sort($ids, SORT_NUMERIC);
        return $ids;
    }
}
