<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

use Hyva\AdminCompatibility\Model\Sales\OrderTabs;
use Hyva\AdminCompatibility\Plugin\OrderHistoryFragment;
use Magento\Backend\Block\Widget\Tab;
use Magento\Backend\Block\Widget\Tabs;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Registry;
use Magento\Framework\View\LayoutInterface;
use Magento\Sales\Block\Adminhtml\Order\View\Tab\History;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class OrderTabsTest extends TestCase
{
    public function testInformationThenTheDocumentTabsTheOrderHasInTheDesignsOrder(): void
    {
        $tabs = $this->prepare([
            'order_info' => new DataObject(['label' => 'Information']),
            'order_invoices' => new DataObject(['label' => 'Invoices']),
            'order_creditmemos' => new DataObject(['label' => 'Credit Memos']),
            'order_shipments' => new DataObject(['label' => 'Shipments']),
        ], ['order_invoices' => 1, 'order_shipments' => 2, 'order_creditmemos' => 0]);

        self::assertSame(['information', 'invoices', 'shipments'], array_column($tabs, 'slug'));
        self::assertSame(['Information', 'Invoices', 'Shipments'], array_column($tabs, 'label'));
        self::assertSame([null, 1, 2], array_column($tabs, 'count'));
    }

    public function testATabMagentoDoesNotShowIsLeftOut(): void
    {
        $tabs = $this->prepare([
            'order_invoices' => new DataObject(['label' => 'Invoices', 'is_hidden' => true]),
            'order_transactions' => $this->tab(['label' => 'Transactions', 'can_show' => false]),
        ], ['order_invoices' => 3, 'order_transactions' => 2]);

        self::assertSame(['information'], array_column($tabs, 'slug'));
    }

    public function testTransactionsComeLastOfTheStockTabsOnlyWhenThePaymentHasSome(): void
    {
        $registered = [
            'order_transactions' => $this->tab(['label' => 'Transactions', 'can_show' => true]),
            'order_invoices' => new DataObject(['label' => 'Invoices']),
        ];

        $tabs = $this->prepare($registered, ['order_invoices' => 1, 'order_transactions' => 2]);
        self::assertSame(['information', 'invoices', 'transactions'], array_column($tabs, 'slug'));
        self::assertSame(['transactions', 'Transactions', 2], [$tabs[2]['kind'], $tabs[2]['label'], $tabs[2]['count']]);

        self::assertSame(
            ['information', 'invoices'],
            array_column($this->prepare($registered, ['order_invoices' => 1, 'order_transactions' => 0]), 'slug')
        );
    }

    public function testCommentsCountsWrittenCommentsAndShowsMagentosHistory(): void
    {
        $history = $this->createPartialMock(
            History::class,
            ['getFullHistory', 'getTemplate', 'canShowTab', 'isHidden', 'toHtml']
        );
        $history->method('canShowTab')->willReturn(true);
        $history->method('isHidden')->willReturn(false);
        $history->method('getTemplate')->willReturn(OrderHistoryFragment::STOCK_TEMPLATE);
        $history->method('getFullHistory')->willReturn([
            ['title' => 'Closed', 'comment' => 'We refunded it.'],
            ['title' => 'Invoice #1 created', 'comment' => ''],
            ['title' => 'Shipment #1 comment added', 'comment' => ' <br> Left at the door'],
        ]);
        $history->method('toHtml')->willReturn('<ol>history</ol>');

        [, $comments] = $this->prepare(['order_history' => $history], []);

        self::assertSame(['slug' => 'comments', 'label' => 'Comments', 'count' => 2, 'html' => '<ol>history</ol>'], [
            'slug' => $comments['slug'], 'label' => $comments['label'], 'count' => $comments['count'],
            'html' => $comments['html'],
        ]);
    }

    public function testCommentsWithoutWrittenCommentsHasNoTab(): void
    {
        $history = $this->createPartialMock(
            History::class,
            ['getFullHistory', 'getTemplate', 'canShowTab', 'isHidden']
        );
        $history->method('canShowTab')->willReturn(true);
        $history->method('getTemplate')->willReturn(OrderHistoryFragment::STOCK_TEMPLATE);
        $history->method('getFullHistory')->willReturn([['title' => 'Pending', 'comment' => null]]);

        self::assertSame(['information'], array_column($this->prepare(['order_history' => $history], []), 'slug'));
    }

    public function testOtherModulesTabsFollowWithMagentosContentInMagentosOrder(): void
    {
        $block = $this->tab(['label' => 'Warranty claims']);
        $block->method('toHtml')->willReturn('<table>claims</table>');
        $tabs = $this->prepare([
            'order_info' => new DataObject(['label' => 'Information']),
            'vendor_points' => $this->tab(
                ['label' => 'Loyalty points', 'url' => 'https://example.test/points', 'class' => 'ajax']
            ),
            'order_warranty' => $block,
            'order_invoices' => new DataObject(['label' => 'Invoices']),
            'vendor_fraud' => new DataObject(
                ['label' => 'Fraud <b>check</b>', 'content' => '<p>Low risk</p>', 'after' => 'order_info']
            ),
            'vendor_hidden' => $this->tab(['label' => 'Hidden', 'is_hidden' => true]),
        ], ['order_invoices' => 1]);

        self::assertSame(
            ['information', 'invoices', 'vendor-fraud', 'vendor-points', 'warranty'],
            array_column($tabs, 'slug')
        );
        self::assertSame(
            ['Fraud check', 'Loyalty points', 'Warranty claims'],
            array_column(array_slice($tabs, 2), 'label')
        );
        self::assertSame('<p>Low risk</p>', $tabs[2]['html']);
        self::assertSame('https://example.test/points', $tabs[3]['url']);
        self::assertArrayNotHasKey('html', $tabs[3]);
        self::assertSame('<table>claims</table>', $tabs[4]['html']);
        self::assertSame('module', $tabs[4]['kind']);
        self::assertSame('sales/order/view|order_warranty', $tabs[4]['original']);
    }

    public function testAModulesTabThatRunsMagentosScriptsLinksToTheOriginalPage(): void
    {
        $returns = $this->tab(['label' => 'Returns']);
        $returns->method('toHtml')->willReturn(
            '<div id="order_rma"><table></table></div><script>order_rmaJsObject = 1;</script>'
        );
        $widget = $this->tab(['label' => 'Notes']);
        $widget->method('toHtml')->willReturn('<div data-mage-init=\'{"notes":{}}\'></div>');

        $tabs = $this->prepare(['order_rma' => $returns, 'vendor_notes' => $widget], []);

        self::assertSame(['information', 'rma', 'vendor-notes'], array_column($tabs, 'slug'));
        foreach ([1 => 'order_rma', 2 => 'vendor_notes'] as $index => $id) {
            self::assertArrayNotHasKey('html', $tabs[$index]);
            self::assertSame('sales/order/view|' . $id, $tabs[$index]['href']);
        }
    }

    public function testTheTabRowAloneRendersNoContent(): void
    {
        $block = $this->tab(['label' => 'Warranty claims']);
        $block->expects(self::never())->method('toHtml');

        $tabs = $this->prepare(['order_warranty' => $block], [], false);

        self::assertSame(['information', 'warranty'], array_column($tabs, 'slug'));
        self::assertArrayNotHasKey('html', $tabs[1]);
    }

    public function testATabWithOneRecordLinksToItsPageAndOneWithSeveralOpensItsPanel(): void
    {
        $tabs = $this->prepare([
            'order_invoices' => new DataObject(['label' => 'Invoices']),
            'order_shipments' => new DataObject(['label' => 'Shipments']),
            'order_creditmemos' => new DataObject(['label' => 'Credit Memos']),
        ], ['order_invoices' => 1, 'order_shipments' => 3, 'order_creditmemos' => 1], true, [
            'order_invoices' => 'https://example.test/admin/sales/order_invoice/view/invoice_id/4/',
            // A link for a tab listing several is not used: the tab opens the panel listing them.
            'order_shipments' => 'https://example.test/admin/admin/order_shipment/view/shipment_id/5/',
        ]);

        self::assertSame(
            [
                'information' => null,
                'invoices' => 'https://example.test/admin/sales/order_invoice/view/invoice_id/4/',
                'shipments' => null,
                // One the admin may not open has no link: it keeps its panel.
                'credit-memos' => null,
            ],
            array_combine(
                array_column($tabs, 'slug'),
                array_map(static fn (array $tab): ?string => $tab['href'] ?? null, $tabs)
            )
        );
        self::assertSame([null, 1, 3, 1], array_column($tabs, 'count'));
    }

    public function testADocumentPageShowsTheOrdersTabsAsLinksWithItsOwnCurrent(): void
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(true);
        $history = $this->createPartialMock(History::class, ['getFullHistory']);
        $history->method('getFullHistory')->willReturn([['comment' => 'Left at the door'], ['comment' => '']]);
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('createBlock')->willReturn($history);
        $registry = $this->createMock(Registry::class);
        $registry->method('registry')->willReturn(null);
        $registry->expects(self::once())->method('register');
        $registry->expects(self::once())->method('unregister')->with('current_order');
        $order = $this->createStub(Order::class);

        $tabs = (new OrderTabs($authorization, $registry))->forDocument(
            $layout,
            $order,
            ['order_invoices' => 2, 'order_shipments' => 1, 'order_creditmemos' => 0, 'order_transactions' => 0],
            ['order_shipments' => 'https://example.test/shipment/7'],
            'order_invoices',
            'https://example.test/order/9'
        );

        self::assertSame([
            ['information', 'https://example.test/order/9', false, null],
            // Several invoices: the order's Invoices panel lists them.
            ['invoices', 'https://example.test/order/9#invoices', true, 2],
            ['shipments', 'https://example.test/shipment/7', false, 1],
            ['comments', 'https://example.test/order/9#comments', false, 1],
        ], array_map(
            static fn (array $tab): array => [$tab['slug'], $tab['href'], $tab['current'], $tab['count']],
            $tabs
        ));
        self::assertSame([], (new OrderTabs($authorization, $registry))->forDocument(
            $layout,
            $order,
            [],
            [],
            'order_invoices',
            ''
        ));
    }

    /**
     * @param array<string, DataObject> $registered
     * @param array<string, int> $counts
     */
    private function prepare(array $registered, array $counts, bool $content = true, array $links = []): array
    {
        $tabs = $this->getMockBuilder(Tabs::class)->disableOriginalConstructor()->onlyMethods(['getUrl'])->getMock();
        $tabs->method('getUrl')->willReturnCallback(
            static fn (string $route, array $params): string => $route . '|' . $params['active_tab']
        );
        (new \ReflectionProperty(Tabs::class, '_tabs'))->setValue($tabs, $registered);
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getBlock')->willReturnMap([['sales_order_tabs', $tabs]]);
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(true);
        $order = $this->createStub(Order::class);
        $order->method('getId')->willReturn(9);

        return (new OrderTabs($authorization, $this->createStub(Registry::class)))
            ->prepare($layout, $order, $counts, $content, $links);
    }

    private function tab(array $data): Tab
    {
        $tab = $this->getMockBuilder(Tab::class)->disableOriginalConstructor()->onlyMethods(['toHtml'])->getMock();
        $tab->setData($data);

        return $tab;
    }
}
