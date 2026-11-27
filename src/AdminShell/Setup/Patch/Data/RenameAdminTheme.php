<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Setup\Patch\Data;

use Magento\Framework\App\Area;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Framework\View\Design\ThemeInterface;

class RenameAdminTheme implements DataPatchInterface
{
    private const THEME_RENAMES = [
        'Hyva/next-reset' => ['Hyva/admin-reset', 'Hyvä Admin Base', 'Magento/backend'],
        'Hyva/next' => ['Hyva/admin', 'Hyvä Admin', 'Hyva/admin-reset'],
    ];

    private const CONFIG_PATH_RENAMES = [
        'admin/hyva_admin_next/enabled' => 'admin/hyva_admin/enabled',
        'admin/hyva_admin_next/theme' => 'admin/hyva_admin/theme',
    ];

    public function __construct(private readonly ModuleDataSetupInterface $moduleDataSetup)
    {
    }

    public function apply(): self
    {
        $connection = $this->moduleDataSetup->getConnection();
        $this->renameThemes($connection, $this->moduleDataSetup->getTable('theme'));
        $this->renameConfig($connection, $this->moduleDataSetup->getTable('core_config_data'));

        return $this;
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }

    private function renameThemes(AdapterInterface $connection, string $table): void
    {
        foreach (self::THEME_RENAMES as $oldPath => [$newPath, $title, $parentPath]) {
            $oldId = $this->findThemeId($connection, $table, $oldPath);
            if ($oldId === null) {
                continue;
            }

            $newId = $this->findThemeId($connection, $table, $newPath) ?? $oldId;
            $parentId = $this->findThemeId($connection, $table, $parentPath);
            $data = [
                'theme_path' => $newPath,
                'code' => $newPath,
                'theme_title' => $title,
                'type' => ThemeInterface::TYPE_PHYSICAL,
            ];
            if ($parentId !== null) {
                $data['parent_id'] = $parentId;
            }
            $connection->update($table, $data, ['theme_id = ?' => $newId]);

            if ($oldId !== $newId && $parentId !== null) {
                $connection->update($table, ['parent_id' => $newId], [
                    'area = ?' => Area::AREA_ADMINHTML,
                    'parent_id = ?' => $oldId,
                    'theme_id <> ?' => $newId,
                ]);
            }
        }
    }

    private function findThemeId(AdapterInterface $connection, string $table, string $path): ?int
    {
        $id = $connection->fetchOne($connection->select()
            ->from($table, ['theme_id'])
            ->where('area = ?', Area::AREA_ADMINHTML)
            ->where('theme_path = ?', $path)
            ->order(['type ASC', 'theme_id ASC'])
            ->limit(1));

        return $id ? (int) $id : null;
    }

    private function renameConfig(AdapterInterface $connection, string $table): void
    {
        foreach (self::CONFIG_PATH_RENAMES as $oldPath => $newPath) {
            $rows = $connection->fetchAll($connection->select()
                ->from($table, ['config_id', 'scope', 'scope_id', 'value'])
                ->where('path = ?', $oldPath));
            if (!$rows) {
                continue;
            }

            $configIds = array_column($rows, 'config_id');
            $newRows = array_map(static function (array $row) use ($newPath): array {
                unset($row['config_id']);
                $row['path'] = $newPath;
                return $row;
            }, $rows);

            $connection->insertOnDuplicate($table, $newRows, ['path']);
            $connection->delete($table, ['config_id IN (?)' => $configIds, 'path = ?' => $oldPath]);
        }

        $connection->update($table, ['value' => 'Hyva/admin'], [
            'path IN (?)' => ['admin/hyva_admin/theme', 'admin/system_admin_design/active_theme'],
            'value IN (?)' => array_keys(self::THEME_RENAMES),
        ]);
    }
}
