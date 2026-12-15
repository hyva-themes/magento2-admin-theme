<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Setup\Patch\Data;

use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Moves a Hyvä Admin theme stored under Mage-OS's Admin Design to admin/hyva_admin/theme.
 *
 * Admin Design no longer lists Hyvä Admin themes, so a stored one would show as another option and be replaced on the
 * next save. A Hyvä theme there used to win over admin/hyva_admin/theme, so it is copied there, and the Admin Design
 * value is removed: pages in the original admin already used the default admin theme instead of it (SelectTheme),
 * which is what Admin Design falls back to without a stored value. Nothing a store renders changes.
 */
class MoveAdminDesignTheme implements DataPatchInterface
{
    private const ACTIVE_THEME = 'admin/system_admin_design/active_theme';
    private const HYVA_THEME = 'admin/hyva_admin/theme';
    private const RESET_PATH = 'Hyva/admin-reset';
    private const SHELL_PATH = 'Hyva/admin';

    public function __construct(private readonly ModuleDataSetupInterface $moduleDataSetup)
    {
    }

    public function apply(): self
    {
        $connection = $this->moduleDataSetup->getConnection();
        $configTable = $this->moduleDataSetup->getTable('core_config_data');
        $value = $connection->fetchOne($connection->select()
            ->from($configTable, ['value'])
            ->where('path = ?', self::ACTIVE_THEME)
            ->where('scope = ?', ScopeConfigInterface::SCOPE_TYPE_DEFAULT)
            ->where('scope_id = ?', 0));
        if (!is_string($value) || $value === '') {
            return $this;
        }

        $themes = [];
        foreach ($connection->fetchAll($connection->select()
            ->from($this->moduleDataSetup->getTable('theme'), ['theme_id', 'parent_id', 'theme_path'])
            ->where('area = ?', Area::AREA_ADMINHTML)) as $row) {
            $themes[(string) $row['theme_id']] = $row;
        }
        $chain = $this->getChain($themes, $value);
        if (!in_array(self::RESET_PATH, $chain, true)) {
            return $this;
        }

        if (in_array(self::SHELL_PATH, $chain, true)) {
            $connection->insertOnDuplicate($configTable, [
                'scope' => ScopeConfigInterface::SCOPE_TYPE_DEFAULT,
                'scope_id' => 0,
                'path' => self::HYVA_THEME,
                'value' => $chain[0],
            ], ['value']);
        }
        $connection->delete($configTable, [
            'path = ?' => self::ACTIVE_THEME,
            'scope = ?' => ScopeConfigInterface::SCOPE_TYPE_DEFAULT,
            'scope_id = ?' => 0,
        ]);

        return $this;
    }

    public static function getDependencies(): array
    {
        return [RenameAdminTheme::class];
    }

    public function getAliases(): array
    {
        return [];
    }

    /**
     * Theme paths from the stored theme (a path or an id) up to its root, or none when it is not registered.
     *
     * @param array<int|string, array{theme_id: mixed, parent_id: mixed, theme_path: mixed}> $themes
     * @return string[]
     */
    private function getChain(array $themes, string $value): array
    {
        $current = null;
        foreach ($themes as $id => $row) {
            if ($row['theme_path'] === $value || (string) $id === $value) {
                $current = $row;
                break;
            }
        }

        $chain = [];
        while ($current !== null && count($chain) < count($themes)) {
            $chain[] = (string) $current['theme_path'];
            $current = $themes[(string) $current['parent_id']] ?? null;
        }

        return $chain;
    }
}
