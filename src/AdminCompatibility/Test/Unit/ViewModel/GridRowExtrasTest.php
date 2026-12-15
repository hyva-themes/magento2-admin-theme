<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\ViewModel;

use Hyva\AdminCompatibility\Model\Grid\RowMenu\RowGuardInterface;
use Hyva\AdminCompatibility\ViewModel\GridRowExtras;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use PHPUnit\Framework\TestCase;

class GridRowExtrasTest extends TestCase
{
    private const BULK = [
        'field' => 'selected',
        'selectionFormat' => 'array',
        'actions' => [
            'cancel' => ['url' => '/cancel', 'label' => 'Cancel', 'message' => 'Cancel the selected orders?',
                'option' => [],
                'fields' => ['namespace' => 'sales_order_grid']],
            'pdf' => ['url' => '/pdf', 'label' => 'Print', 'message' => '', 'option' => [], 'download' => true,
                'fields' => ['namespace' => 'sales_order_grid']],
        ],
    ];

    public function testLabelColumnHeadsTheMenuWithThatFieldWhenTheRowHasIt(): void
    {
        $extras = $this->extras(true);

        self::assertSame('LEPO-ARM', $extras->label(['label_column' => 'sku'], 'Lepo Armchair', ['sku' => 'LEPO-ARM']));
        self::assertSame('Lepo Armchair', $extras->label(['label_column' => 'sku'], 'Lepo Armchair', ['sku' => ' ']));
        self::assertSame('Lepo Armchair', $extras->label(['label_column' => 'sku'], 'Lepo Armchair'));
    }

    public function testALabelColumnListTakesTheFirstFieldWithAValueAndItsOptionLabel(): void
    {
        $extras = $this->extras(true);
        $config = ['label_column' => ['store_id', 'store_website_id']];
        $columns = ['store_id' => ['choices' => [['value' => '1', 'label' => 'Default Store View']]]];

        $storeView = ['store_id' => '1', 'store_website_id' => '1'];
        $website = ['store_id' => '', 'store_website_id' => '1'];
        $global = ['store_id' => '', 'store_website_id' => ''];

        self::assertSame('Default Store View', $extras->label($config, 'Global', $storeView, $columns));
        self::assertSame('1', $extras->labelValue($config, $website, $columns));
        self::assertSame('Global', $extras->label($config, 'Global', $global, $columns));
    }

    public function testBulkActionsAndLinksBecomeItemsForTheRow(): void
    {
        $extras = $this->extras(true);
        $config = [
            'label' => 'Order #%1',
            'labels' => ['view' => 'View order'],
            'actions' => [
                'print' => ['bulk' => 'pdf', 'label' => 'Print packing slip'],
                'email' => ['route' => 'sales/order/email', 'params' => ['order_id' => 'massaction_id'],
                    'resource' => 'Magento_Sales::email', 'label' => 'Resend confirmation',
                    'confirm' => ['title' => 'Resend #%1?', 'message' => 'Again.']],
                'cancel' => ['bulk' => 'cancel', 'label' => 'Cancel order…',
                    'confirm' => ['title' => 'Cancel order #%1?', 'message' => 'This can’t be undone.']],
            ],
        ];
        $row = ['massaction_id' => '7'];

        self::assertSame('Order #100', $extras->label($config, '100'));
        self::assertSame('View order', $extras->relabel($config, ['view' => ['label' => 'View']])['view']['label']);
        $items = $extras->actions($config, $row, [$row], self::BULK, '100');
        self::assertSame(['row_menu_print', 'row_menu_email', 'row_menu_cancel'], array_keys($items));
        self::assertSame(['namespace' => 'sales_order_grid', 'selected[]' => '7'], $items['row_menu_print']['data']);
        self::assertTrue($items['row_menu_print']['direct'] && $items['row_menu_print']['download']);
        self::assertSame('/sales/order/email?order_id=7', $items['row_menu_email']['href']);
        self::assertSame('Resend #100?', $items['row_menu_email']['confirm']['title']);
        self::assertTrue($items['row_menu_cancel']['post']);
        self::assertSame('Cancel order #100?', $items['row_menu_cancel']['confirm']['title']);
    }

    public function testGuardsAclAndMissingBulkActionsLeaveItemsOut(): void
    {
        $refuse = new class implements RowGuardInterface {
            public function allows(array $row, array $rows): bool
            {
                return false;
            }
        };
        $config = ['actions' => [
            'cancel' => ['bulk' => 'cancel', 'label' => 'Cancel order…', 'guard' => $refuse],
            'hold' => ['bulk' => 'hold', 'label' => 'Hold'],
            'email' => ['route' => 'sales/order/email', 'params' => ['order_id' => 'massaction_id'],
                'resource' => 'Magento_Sales::email', 'label' => 'Resend confirmation'],
        ]];

        self::assertSame([], $this->extras(false)->actions($config, ['massaction_id' => '7'], [], self::BULK, '100'));
    }

    public function testALinkWithSeveralResourcesNeedsEveryOne(): void
    {
        $config = ['actions' => [
            'email' => ['route' => 'sales/order/email', 'params' => ['order_id' => 'massaction_id'],
                'resource' => ['email' => 'Magento_Sales::email', 'emails' => 'Magento_Sales::emails'],
                'label' => 'Resend confirmation'],
        ]];
        $row = ['massaction_id' => '7'];

        $onlyOne = $this->extras(['Magento_Sales::email']);
        self::assertSame([], $onlyOne->actions($config, $row, [$row], null, '100'));
        $both = $this->extras(['Magento_Sales::email', 'Magento_Sales::emails']);
        self::assertSame(['row_menu_email'], array_keys($both->actions($config, $row, [$row], null, '100')));
        $empty = ['actions' => ['email' => ['resource' => []] + $config['actions']['email']]];
        self::assertSame([], $both->actions($empty, $row, [$row], null, '100'));
    }

    /**
     * @param bool|string[] $allowed true/false for every resource, or the resources allowed
     */
    private function extras(bool|array $allowed): GridRowExtras
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            static fn (string $resource): bool => is_array($allowed) ? in_array($resource, $allowed, true) : $allowed
        );
        $urls = $this->createStub(UrlInterface::class);
        $urls->method('getUrl')->willReturnCallback(
            static fn (string $route, array $params): string => '/' . $route . '?' . http_build_query($params)
        );

        return new GridRowExtras($authorization, $urls);
    }
}
