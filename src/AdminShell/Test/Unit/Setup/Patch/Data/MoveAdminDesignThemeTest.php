<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Setup\Patch\Data;

use Hyva\AdminShell\Setup\Patch\Data\MoveAdminDesignTheme;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoveAdminDesignThemeTest extends TestCase
{
    private const THEMES = [
        ['theme_id' => '1', 'parent_id' => null, 'theme_path' => 'Magento/backend'],
        ['theme_id' => '2', 'parent_id' => '1', 'theme_path' => 'MageOS/m137-admin-theme'],
        ['theme_id' => '7', 'parent_id' => '1', 'theme_path' => 'Hyva/admin-reset'],
        ['theme_id' => '8', 'parent_id' => '7', 'theme_path' => 'Hyva/admin'],
        ['theme_id' => '10', 'parent_id' => '8', 'theme_path' => 'Agency/admin'],
    ];

    public static function storedValues(): array
    {
        return [
            'Hyvä child theme' => ['Agency/admin', 'Agency/admin', true],
            'Hyvä child theme by id' => ['10', 'Agency/admin', true],
            'Hyva/admin' => ['Hyva/admin', 'Hyva/admin', true],
            'base theme alone' => ['Hyva/admin-reset', null, true],
            'Mage-OS theme' => ['MageOS/m137-admin-theme', null, false],
            'unregistered theme' => ['Gone/admin', null, false],
            'no value' => [false, null, false],
        ];
    }

    /** @dataProvider storedValues */
    #[DataProvider('storedValues')]
    public function testMovesOnlyHyvaThemesOutOfAdminDesign(
        string|false $stored,
        ?string $expectedHyvaTheme,
        bool $expectedRemoved
    ): void {
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchOne')->willReturn($stored);
        $connection->method('fetchAll')->willReturn(self::THEMES);
        $connection->expects($expectedHyvaTheme === null ? $this->never() : $this->once())
            ->method('insertOnDuplicate')
            ->with('core_config_data', [
                'scope' => 'default',
                'scope_id' => 0,
                'path' => 'admin/hyva_admin/theme',
                'value' => $expectedHyvaTheme,
            ], ['value']);
        $connection->expects($expectedRemoved ? $this->once() : $this->never())
            ->method('delete')
            ->with('core_config_data', [
                'path = ?' => 'admin/system_admin_design/active_theme',
                'scope = ?' => 'default',
                'scope_id = ?' => 0,
            ]);
        $setup = $this->createStub(ModuleDataSetupInterface::class);
        $setup->method('getConnection')->willReturn($connection);
        $setup->method('getTable')->willReturnArgument(0);

        (new MoveAdminDesignTheme($setup))->apply();
    }
}
