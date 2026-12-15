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
use Magento\Backend\Block\Widget\Grid;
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

        // Each kind has its tab, also with none yet (the tab says so); the tab row leaves out a count of 0.
        self::assertSame(['information', 'invoices', 'credit-memos', 'shipments'], array_column($tabs, 'slug'));
        self::assertSame(['Information', 'Invoices', 'Credit memos', 'Shipments'], array_column($tabs, 'label'));
        self::assertSame([null, 1, 0, 2], array_column($tabs, 'count'));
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

    public function testCommentsHistoryCountsWrittenComments(): void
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
        // The panel is the page's own activity, not Magento's rendered history.
        $history->expects(self::never())->method('toHtml');

        [, $comments] = $this->prepare(['order_history' => $history], []);

        self::assertSame(['slug' => 'comments', 'label' => 'Comments history', 'count' => 2], [
            'slug' => $comments['slug'], 'label' => $comments['label'], 'count' => $comments['count'],
        ]);
        self::assertArrayNotHasKey('html', $comments);
    }

    public function testCommentsHistoryIsATabAlsoWithoutWrittenComments(): void
    {
        $history = $this->createPartialMock(
            History::class,
            ['getFullHistory', 'getTemplate', 'canShowTab', 'isHidden']
        );
        $history->method('canShowTab')->willReturn(true);
        $history->method('getTemplate')->willReturn(OrderHistoryFragment::STOCK_TEMPLATE);
        $history->method('getFullHistory')->willReturn([['title' => 'Pending', 'comment' => null]]);

        $tabs = $this->prepare(['order_history' => $history], []);

        self::assertSame(['information', 'comments'], array_column($tabs, 'slug'));
        self::assertSame(0, $tabs[1]['count']);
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
        // Magento's page with the tab open, in the compatibility shell: never the original admin.
        self::assertSame('sales/order/view|order_warranty?hyva_admin_compatibility=1', $tabs[4]['original']);
    }

    public function testAModulesTabThatRunsMagentosScriptsLinksToMagentosPageInTheCompatibilityShell(): void
    {
        $script = $this->tab(['label' => 'Fraud check']);
        $script->method('toHtml')->willReturn('<div id="fraud"></div><script>fraudJsObject = 1;</script>');
        $widget = $this->tab(['label' => 'Notes']);
        $widget->method('toHtml')->willReturn('<div data-mage-init=\'{"notes":{}}\'></div>');

        $tabs = $this->prepare(['vendor_fraud' => $script, 'vendor_notes' => $widget], []);

        self::assertSame(['information', 'vendor-fraud', 'vendor-notes'], array_column($tabs, 'slug'));
        foreach ([1 => 'vendor_fraud', 2 => 'vendor_notes'] as $index => $id) {
            self::assertArrayNotHasKey('html', $tabs[$index]);
            self::assertSame('sales/order/view|' . $id . '?hyva_admin_compatibility=1', $tabs[$index]['href']);
            self::assertStringNotContainsString('hyva_admin_legacy', $tabs[$index]['original']);
        }
    }

    public function testAModulesGridTabOpensTheOrdersListOfItsRecords(): void
    {
        // Adobe Commerce's Returns tab is a grid that Magento renders with its own scripts.
        $returns = $this->grid(['label' => 'Returns']);
        $returns->expects(self::never())->method('toHtml');

        $tabs = $this->prepare(['order_rma' => $returns], []);

        self::assertSame(['information', 'rma'], array_column($tabs, 'slug'));
        self::assertSame(['id' => 'order_rma', 'slug' => 'rma', 'label' => 'Returns', 'kind' => 'module',
            'count' => null, 'href' => 'sales/order/view|order_rma'], $tabs[1]);
    }

    public function testModuleGridIsAVisibleGridTabOfAnotherModule(): void
    {
        $returns = $this->grid(['label' => 'Returns']);
        $hidden = $this->grid(['label' => 'Hidden', 'is_hidden' => true]);
        $layout = $this->layout([
            'order_rma' => $returns,
            'vendor_hidden' => $hidden,
            'vendor_notes' => $this->tab(['label' => 'Notes']),
            'order_invoices' => $this->grid(['label' => 'Invoices']),
        ]);
        $orderTabs = new OrderTabs($this->createStub(AuthorizationInterface::class), $this->createStub(Registry::class));

        self::assertSame(['grid' => $returns, 'label' => 'Returns'], $orderTabs->moduleGrid($layout, 'order_rma'));
        foreach (['vendor_hidden', 'vendor_notes', 'order_invoices', 'unknown'] as $id) {
            self::assertNull($orderTabs->moduleGrid($layout, $id), $id);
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

    public function testEveryDocumentTabOpensItsPanelOnTheOrder(): void
    {
        $tabs = $this->prepare([
            'order_invoices' => new DataObject(['label' => 'Invoices']),
            'order_shipments' => new DataObject(['label' => 'Shipments']),
            'order_creditmemos' => new DataObject(['label' => 'Credit Memos']),
        ], ['order_invoices' => 1, 'order_shipments' => 3, 'order_creditmemos' => 1]);

        self::assertSame(['information', 'invoices', 'credit-memos', 'shipments'], array_column($tabs, 'slug'));
        self::assertSame([], array_column($tabs, 'href'));
        self::assertSame([null, 1, 1, 3], array_column($tabs, 'count'));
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
            ['credit-memos', 'https://example.test/order/9#credit-memos', false, 0],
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
    private function prepare(array $registered, array $counts, bool $content = true): array
    {
        $layout = $this->layout($registered);
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(true);
        $order = $this->createStub(Order::class);
        $order->method('getId')->willReturn(9);

        return (new OrderTabs($authorization, $this->createStub(Registry::class)))
            ->prepare($layout, $order, $counts, $content);
    }

    /**
     * @param array<string, DataObject> $registered
     */
    private function layout(array $registered): LayoutInterface
    {
        $tabs = $this->getMockBuilder(Tabs::class)->disableOriginalConstructor()->onlyMethods(['getUrl'])->getMock();
        $tabs->method('getUrl')->willReturnCallback(
            static fn (string $route, array $params): string => $route . '|' . $params['active_tab']
                . (isset($params['_query']) ? '?' . http_build_query($params['_query']) : '')
        );
        (new \ReflectionProperty(Tabs::class, '_tabs'))->setValue($tabs, $registered);
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getBlock')->willReturnMap([['sales_order_tabs', $tabs]]);

        return $layout;
    }

    private function grid(array $data): Grid
    {
        $grid = $this->getMockBuilder(Grid::class)->disableOriginalConstructor()->onlyMethods(['toHtml'])->getMock();
        $grid->setData($data);

        return $grid;
    }

    private function tab(array $data): Tab
    {
        $tab = $this->getMockBuilder(Tab::class)->disableOriginalConstructor()->onlyMethods(['toHtml'])->getMock();
        $tab->setData($data);

        return $tab;
    }
}
