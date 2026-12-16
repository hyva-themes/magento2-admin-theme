<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\ListingExtensions;
use Hyva\AdminCompatibility\Model\Grid\PreparedAdminAction;
use Hyva\AdminCompatibility\Model\Grid\RowActions;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Phrase;
use PHPUnit\Framework\TestCase;

/**
 * Magento's "__disableTmpl" on a row action and in its confirm: the native grid prints strings literally, so the key
 * goes where it leaves no string templated, and the original grid stays where Magento would still evaluate one.
 */
class RowActionsTest extends TestCase
{
    private const COLUMNS = ['actions' => ['cell' => 'actions']];
    private const DELETE = 'https://shop.test/admin/pagebuilder/template/delete/template_id/3/key/abc/';

    public function testPageBuilderTemplateDeletePassesWithoutTheKeys(): void
    {
        // Magento_PageBuilder's TemplateManagerActions::prepareDataSource(), with the escaped template name.
        $delete = [
            'label' => new Phrase('Delete'),
            'href' => self::DELETE,
            'confirm' => [
                'title' => new Phrase('Delete %1?', ['Hero &amp; banner']),
                'message' => new Phrase(
                    'Are you sure you want to permanently delete template %1?',
                    ['Hero &amp; banner']
                ),
                '__disableTmpl' => true,
            ],
            'post' => true,
            '__disableTmpl' => true,
        ];
        $rows = [['template_id' => '3', 'actions' => ['delete' => $delete]]];
        // No row action adapter is registered for the grid any more; the listing hands the action on unchanged.
        $rows = (new ListingExtensions())->rows('pagebuilder_template_grid', self::COLUMNS, $rows, $this->actions());

        $prepared = $this->actions()->prepare(self::COLUMNS, $rows);

        self::assertNotNull($prepared);
        self::assertTrue($prepared['hasPostActions']);
        $action = $prepared['items'][0]['actions']['delete'];
        self::assertArrayNotHasKey('__disableTmpl', $action);
        self::assertSame(['title', 'message'], array_keys($action['confirm']));
        self::assertSame('Delete Hero &amp; banner?', (string) $action['confirm']['title']);
    }

    public function testSanitizedTemplateSyntaxIsKeptLiterally(): void
    {
        // Magento's data provider Sanitizer marks each string that contains "${" with ['<key>' => true].
        $edit = [
            'label' => 'Edit ${ $.name }',
            'href' => 'https://shop.test/admin/vendor/item/edit/id/3/',
            '__disableTmpl' => ['label' => true],
        ];
        $prepared = $this->actions()->prepare(self::COLUMNS, [['actions' => ['edit' => $edit]]]);

        self::assertSame(
            ['label' => 'Edit ${ $.name }', 'href' => 'https://shop.test/admin/vendor/item/edit/id/3/'],
            $prepared['items'][0]['actions']['edit']
        );
    }

    public function testAFlagWithoutTemplatesToCoverIsDropped(): void
    {
        foreach ([false, ['label' => false], ['href' => 2], []] as $flag) {
            $edit = ['label' => 'Edit', 'href' => 'https://shop.test/admin/vendor/item/edit/id/3/'];
            $actions = ['edit' => $edit + ['__disableTmpl' => $flag]];
            $prepared = $this->actions()->prepare(self::COLUMNS, [['actions' => $actions]]);

            self::assertSame($edit, $prepared['items'][0]['actions']['edit'], json_encode($flag));
        }
    }

    public function testATemplateMagentoWouldStillEvaluateKeepsTheOriginalGrid(): void
    {
        $edit = ['label' => 'Edit ${ $.name }', 'href' => 'https://shop.test/admin/vendor/item/edit/id/3/'];
        foreach ([false, ['label' => false], ['label' => 2], ['href' => true], 'yes'] as $flag) {
            $actions = ['edit' => $edit + ['__disableTmpl' => $flag]];
            self::assertNull($this->actions()->prepare(self::COLUMNS, [['actions' => $actions]]), json_encode($flag));
        }

        // The confirm has a setting of its own (mage/utils/template.js keeps one per object).
        $delete = ['label' => 'Delete', 'href' => self::DELETE, 'post' => true, '__disableTmpl' => true,
            'confirm' => [
                'title' => 'Delete', 'message' => 'Delete ${ $.name }?', '__disableTmpl' => ['title' => true],
            ]];
        self::assertNull($this->actions()->prepare(self::COLUMNS, [['actions' => ['delete' => $delete]]]));

        // A confirm that holds nothing but the key still opens Magento's dialog.
        $delete['confirm'] = ['__disableTmpl' => true];
        self::assertNull($this->actions()->prepare(self::COLUMNS, [['actions' => ['delete' => $delete]]]));
    }

    public function testAPostToAControllerThatAuthorisesAtDispatchIsKept(): void
    {
        // No declared resource, and the controller checks its ACL in _isAllowed(): shown, as Magento shows it.
        $href = 'https://shop.test/admin/vendor/item/archive/id/3/key/abc/';
        $archive = ['label' => 'Archive', 'href' => $href, 'post' => true, 'confirm' => [
            'title' => 'Archive item?', 'message' => 'It moves to the archive.',
        ]];
        $rows = [['actions' => ['archive' => $archive]]];

        $prepared = $this->actions(['url' => $href, 'resource' => null])->prepare(self::COLUMNS, $rows);

        self::assertTrue($prepared['hasPostActions']);
        self::assertSame($href, $prepared['items'][0]['actions']['archive']['href']);
        // A URL that reaches no admin controller accepting the post keeps the original grid.
        self::assertNull($this->actions(null)->prepare(self::COLUMNS, $rows));
    }

    private function actions(?array $target = null): RowActions
    {
        $url = $this->createStub(UrlInterface::class);
        $url->method('getBaseUrl')->willReturn('https://shop.test/');
        $url->method('getAreaFrontName')->willReturn('admin');
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(true);

        $prepared = $this->createStub(PreparedAdminAction::class);
        $prepared->method('adminTarget')->willReturn($target);

        return new RowActions(
            $url,
            $authorization,
            ['pagebuilder/template/delete' => 'Magento_PageBuilder::template_delete'],
            ['vendor/item/edit' => 'Vendor_Items::items'],
            [],
            [],
            $prepared
        );
    }
}
