<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\ViewModel;

use Hyva\AdminCompatibility\ViewModel\GridRowMenu;
use PHPUnit\Framework\TestCase;

class GridRowMenuTest extends TestCase
{
    public function testOpensFirstKeepsDeclaredOrderAndPutsDestructiveActionsLast(): void
    {
        $items = (new GridRowMenu())->items([
            'delete' => ['href' => '/admin/cms/page/delete', 'label' => 'Delete', 'post' => true,
                'confirm' => ['title' => 'Delete', 'message' => 'Sure?']],
            'preview' => ['href' => 'https://example.test/page', 'label' => 'View', 'target' => '_blank'],
            'edit' => ['href' => '/admin/cms/page/edit', 'label' => 'Edit'],
            'hidden' => ['href' => '/admin/x', 'label' => 'Hidden', 'hidden' => true],
            'cms' => ['href' => '/admin/hyva_cms/edit', 'label' => 'Edit with Hyvä CMS'],
            'thirdparty' => ['href' => '/admin/vendor/sync', 'label' => 'Sync now'],
        ]);

        self::assertSame(['edit', 'preview', 'cms', 'thirdparty', 'delete'], array_column($items, 'key'));
        self::assertSame([false, false, false, false, true], array_column($items, 'destructive'));
        self::assertSame(
            ['compatibility/pencil', 'menu/external-link', 'compatibility/pencil', 'menu/arrow-right', 'menu/trash-2'],
            array_column($items, 'icon')
        );
    }

    public function testLegacyNumericActionsKeepTheirOrderAndNeverDisappear(): void
    {
        $items = (new GridRowMenu())->items([
            0 => ['href' => '/admin/a', 'label' => 'Download'],
            1 => ['href' => '/admin/b', 'label' => 'Cancel order'],
            2 => ['href' => '/admin/c', 'label' => 'Print'],
        ]);

        self::assertSame([0, 2, 1], array_column($items, 'key'));
        self::assertSame(['compatibility/download', 'compatibility/printer', 'menu/ban'], array_column($items, 'icon'));
    }

    public function testBulkDeleteBecomesARowDeleteOnlyWhenTheRowHasNone(): void
    {
        $menu = new GridRowMenu();
        $bulk = [
            'field' => 'selected',
            'selectionFormat' => 'array',
            'excludedSelection' => true,
            'actions' => [
                'status' => ['url' => '/admin/catalog/product/massStatus', 'label' => 'Change status',
                    'option' => ['x']],
                'delete' => ['url' => '/admin/catalog/product/massDelete', 'label' => 'Delete',
                    'message' => 'Delete selected items?', 'option' => [],
                    'fields' => ['namespace' => 'product_listing', 'filters[placeholder]' => 'true']],
            ],
        ];
        $bulkDelete = $menu->bulkDelete($bulk);
        self::assertNotNull($bulkDelete);
        $rowDelete = $menu->deleteFromBulk($bulkDelete, 7, 'Atlas Pouf');

        self::assertSame('/admin/catalog/product/massDelete', $rowDelete['href']);
        self::assertTrue($rowDelete['post']);
        self::assertSame(
            ['namespace' => 'product_listing', 'filters[placeholder]' => 'true', 'selected[]' => '7'],
            $rowDelete['data']
        );
        self::assertSame('This can’t be undone.', $rowDelete['confirm']['message']);
        self::assertSame('Delete Atlas Pouf?', $rowDelete['confirm']['title']);
        self::assertSame('Delete selected items?', $bulkDelete['message']);

        $items = $menu->items(['edit' => ['href' => '/admin/e', 'label' => 'Edit']], $rowDelete);
        self::assertSame(['edit', 'delete'], array_column($items, 'key'));
        self::assertTrue($items[1]['destructive']);

        $own = $menu->items([
            'edit' => ['href' => '/admin/e', 'label' => 'Edit'],
            'delete' => ['href' => '/admin/d', 'label' => 'Delete', 'post' => true,
                'confirm' => ['title' => 'Delete', 'message' => 'Sure?']],
        ], $rowDelete);
        self::assertSame('/admin/d', $own[1]['action']['href']);
        self::assertCount(2, $own);
    }

    public function testLegacyBulkDeletePostsTheRecordInTheMassActionField(): void
    {
        $menu = new GridRowMenu();
        $bulkDelete = $menu->bulkDelete(['field' => 'search', 'actions' => [
            'delete' => ['url' => '/admin/search/term/massDelete', 'label' => 'Delete', 'message' => 'Sure?'],
        ]]);

        self::assertSame(
            ['search' => '12', 'massaction_prepare_key' => 'search'],
            $menu->deleteFromBulk($bulkDelete, '12', '')['data']
        );
        $direct = $menu->bulkDelete(['actions' => [
            'delete' => ['url' => '/admin/x', 'label' => 'Delete', 'direct' => true],
        ]]);
        self::assertSame('/admin/x', $direct['url']);
        self::assertNotEmpty($menu->deleteFromBulk($direct, '3', 'Feed')['confirm']);
        self::assertNull($menu->bulkDelete(['actions' => [
            'delete' => ['url' => '/admin/x', 'label' => 'Delete', 'download' => true],
        ]]));
        self::assertNull($menu->bulkDelete(null));
    }

    public function testRowsWithTheirOwnDeleteKeepTheBulkDeleteAwayFromTheOthers(): void
    {
        $menu = new GridRowMenu();
        $rows = [
            ['actions' => ['edit' => ['href' => '/admin/e/1', 'label' => 'Edit']]],
            ['actions' => ['edit' => ['href' => '/admin/e/2', 'label' => 'Edit'],
                'delete' => ['href' => '/admin/d/2', 'label' => 'Delete', 'post' => true]]],
        ];

        self::assertTrue($menu->rowsHaveDelete($rows, ['actions']));
        self::assertFalse($menu->rowsHaveDelete([$rows[0]], ['actions']));
        self::assertFalse($menu->rowsHaveDelete($rows, ['other']));
    }
}
