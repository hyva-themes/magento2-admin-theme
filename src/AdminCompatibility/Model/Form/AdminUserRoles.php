<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\User\Block\User\Edit\Tab\Roles;
use Magento\User\Model\User;

class AdminUserRoles
{
    public function __construct(
        private readonly ObjectManagerInterface $objects,
        private readonly array $roleGrid = []
    ) {
    }

    public function prepare(LayoutInterface $layout, User $user): ?array
    {
        $grid = $layout->createBlock(Roles::class);
        $class = str_ends_with($grid::class, '\\Interceptor') ? get_parent_class($grid) : $grid::class;
        if (!in_array($class, [Roles::class, $this->roleGrid['class'] ?? null], true)
            || $grid->getTemplate() !== 'Magento_Backend::widget/grid/extended.phtml'
        ) {
            return null;
        }
        $multiple = $class !== Roles::class;
        $grid->setDefaultLimit(0)->setTemplate('')->toHtml();
        $columns = $grid->getColumnSet()->getColumns();
        $expected = ['assigned_user_role', 'role_name'];
        if ($multiple) {
            $expected[] = 'role_expiry';
        }
        if (array_keys($columns) !== $expected || $columns['role_name']->getIndex() !== 'role_name'
            || (!$multiple && $columns['assigned_user_role']->getType() !== 'radio')
            || ($multiple && ($columns['assigned_user_role']->getData('renderer') !== $this->roleGrid['assignedRenderer']
                || $columns['role_expiry']->getData('renderer') !== $this->roleGrid['expiryRenderer']))
        ) {
            return null;
        }
        $selected = $grid->getSelectedRoles();
        if (!is_array($selected)) {
            return null;
        }
        $selected = array_map('intval', $selected);
        $id = (int) $user->getId();
        $expiries = $multiple && $id ? $this->objects->get($this->roleGrid['expiryProvider'])->getLocalExpiryMap($id) : [];
        $draft = $user->getData('role_expiry');
        if ($multiple && is_array($draft)) {
            $expiries = array_replace($expiries, array_filter($draft, 'is_string'));
        }
        $rows = [];
        $collection = $grid->getCollection();
        foreach ($collection as $role) {
            $roleId = (int) $role->getId();
            $rows[$roleId] = [
                'label' => (string) $role->getRoleName(),
                'checked' => in_array($roleId, $selected, true),
                'expiry' => $expiries[$roleId] ?? '',
            ];
        }
        if (count($rows) !== (int) $collection->getSize() || array_diff($selected, array_keys($rows))) {
            return null;
        }
        $effective = $multiple && $id
            ? $layout->createBlock($this->roleGrid['effectiveBlock'])->getEffectivePermissions()
            : null;

        return ['multiple' => $multiple, 'rows' => $rows, 'effective' => $effective];
    }
}
