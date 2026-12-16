<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminFoundation\Model\Routing\RoutePreparationInitializerInterface;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\System\Store as SystemStore;

/**
 * Applies Adobe Commerce's website permissions before a native page prepares its record.
 *
 * Magento_AdminGws sets the admin's role on controller_action_predispatch, after the admin design (and so the native
 * page) is chosen; until then it treats every admin as unrestricted, and a product loads with nothing locked. This does
 * what its predispatch observer does to the role, the store lists and single store mode, so the record loads as
 * Magento's page loads it. Its own observer repeats it later. Nothing of Magento_AdminGws loads where it is disabled.
 */
class AdminGwsRole implements RoutePreparationInitializerInterface
{
    private const MODULE = 'Magento_AdminGws';
    private const ROLE = \Magento\AdminGws\Model\Role::class;

    public function __construct(
        private readonly Manager $modules,
        private readonly Session $session,
        private readonly ObjectManagerInterface $objects,
        private readonly StoreManagerInterface $stores,
        private readonly SystemStore $systemStore
    ) {
    }

    public function beforeRoutePreparation(): void
    {
        if (!$this->modules->isEnabled(self::MODULE) || !$this->session->isLoggedIn()) {
            return;
        }
        $role = $this->session->getUser()?->getRole();
        if (!$role) {
            return;
        }
        if (!$role->getGwsDataIsset()) {
            $role->load($role->getRoleId());
        }
        $gws = $this->objects->get(self::ROLE);
        $gws->setAdminRole($role);
        if (!$gws->getIsAll()) {
            $this->stores->setIsSingleStoreModeAllowed(false);
            $this->systemStore->setIsAdminScopeAllowed(false);
            $this->systemStore->reload();
        }
    }

    /**
     * Whether the admin's role is limited to some websites or stores. Magento's store switchers then list only those
     * and no default scope (Magento_AdminGws narrows its switcher block just before printing it).
     */
    public function isRestricted(): bool
    {
        return $this->modules->isEnabled(self::MODULE) && $this->session->isLoggedIn()
            && !$this->objects->get(self::ROLE)->getIsAll();
    }

    /**
     * Whether the admin may open configuration at this scope, as Magento_AdminGws decides it for the configuration
     * pages (Controllers::hasRequestedScopeAccess()): a store view the role has, a website the role has explicitly,
     * never the default. An unrestricted role may open every scope.
     *
     * @param string $scope "stores", "websites" or "default".
     */
    public function allowsScope(string $scope, int $id = 0): bool
    {
        if (!$this->isRestricted()) {
            return true;
        }
        $role = $this->objects->get(self::ROLE);

        return match ($scope) {
            'stores' => $id > 0 && (bool) $role->hasStoreAccess($id),
            'websites' => $id > 0 && (bool) $role->hasWebsiteAccess($id, true),
            default => false,
        };
    }
}
