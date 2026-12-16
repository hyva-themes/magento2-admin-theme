<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

use Hyva\AdminCompatibility\Model\Grid\PreparedAdminAction;
use Hyva\AdminCompatibility\Model\Sales\StockSalesLayout;
use Hyva\AdminCompatibility\Test\Unit\Model\Sales\Fixture\ButtonContributor;
use Hyva\AdminCompatibility\Test\Unit\Model\Sales\Fixture\MarkupContributor;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Backend\Block\Widget\Button;
use Magento\Backend\Block\Widget\Button\Item as ButtonItem;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Backend\Block\Widget\Container;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Layout\ConfigCondition;
use Magento\Framework\View\LayoutInterface;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class StockSalesLayoutTest extends TestCase
{
    private const BRAINTREE = 'PayPal\Braintree\Block\Adminhtml\Order\Braintree';
    private const BRAINTREE_TEMPLATE = 'PayPal_Braintree::info.phtml';

    public function testRejectsAnUndeclaredBlockOfAnotherModule(): void
    {
        self::assertFalse($this->layout()->supports($this->orderLayout(self::BRAINTREE, self::BRAINTREE_TEMPLATE), []));
    }

    public function testAcceptsADeclaredNativeBlock(): void
    {
        $layout = $this->layout([self::BRAINTREE, self::BRAINTREE_TEMPLATE]);

        self::assertTrue($layout->supports($this->orderLayout(self::BRAINTREE, self::BRAINTREE_TEMPLATE), []));
    }

    public function testDeclarationCoversOnlyItsOwnTemplate(): void
    {
        $layout = $this->layout([self::BRAINTREE, self::BRAINTREE_TEMPLATE]);

        self::assertFalse($layout->supports($this->orderLayout(self::BRAINTREE, 'PayPal_Braintree::other.phtml'), []));
        self::assertFalse(
            $layout->supports($this->orderLayout('Vendor\Module\Block\Other', self::BRAINTREE_TEMPLATE), [])
        );
    }

    public function testRecognisesNativeBlocksByDeclarationOrTemplateArgument(): void
    {
        $block = $this->createPartialMock(Template::class, ['getTemplate']);
        $block->method('getTemplate')->willReturn(self::BRAINTREE_TEMPLATE);

        self::assertFalse($this->layout()->isNativeBlock($block));
        self::assertTrue($this->layout([$block::class, self::BRAINTREE_TEMPLATE])->isNativeBlock($block));
        self::assertFalse($this->layout([$block::class, 'Vendor_Module::other.phtml'])->isNativeBlock($block));

        $block->setData('hyva_admin_native_template', self::BRAINTREE_TEMPLATE);
        self::assertTrue($this->layout()->isNativeBlock($block));
    }

    public function testBlockWithoutTemplateIsNotNative(): void
    {
        $block = $this->createPartialMock(Template::class, ['getTemplate']);
        $block->method('getTemplate')->willReturn('');

        self::assertFalse($this->layout([$block::class, ''])->isNativeBlock($block));
    }

    public function testAcceptsTotalsRowsOfOtherModulesWithSetterActionsOnly(): void
    {
        $row = '<block class="Magento\\Sales\\Block\\Adminhtml\\Order\\Totals\\Item" name="customerbalance"'
            . ' template="Vendor_Module::totals.phtml">%s</block>';
        $totals = static fn (string $body): \SimpleXMLElement => new \SimpleXMLElement(
            '<layout><referenceBlock name="order_totals">' . sprintf($row, $body) . '</referenceBlock></layout>'
        );

        self::assertTrue($this->layout()->supports($totals('<action method="setLabel"><argument name="value"'
            . ' xsi:type="string" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">Store Credit</argument></action>'), []));
        self::assertFalse($this->layout()->supports($totals('<action method="addTotal"/>'), []));
        self::assertFalse($this->layout()->supports(new \SimpleXMLElement(
            '<layout><referenceBlock name="order_info">' . sprintf($row, '') . '</referenceBlock></layout>'
        ), []));
    }

    public function testAcceptsNameColumnsOfOtherProductTypes(): void
    {
        $column = static fn (string $name, string $group): \SimpleXMLElement => new \SimpleXMLElement(
            '<layout><referenceBlock name="order_items"><block class="Vendor\\GiftCard\\Block\\Name" name="' . $name . '"'
            . ' template="Magento_Sales::items/column/name.phtml" group="' . $group . '"/></referenceBlock></layout>'
        );

        self::assertTrue($this->layout()->supports($column('column_name_giftcard', 'column'), []));
        self::assertFalse($this->layout()->supports($column('column_price_giftcard', 'column'), []));
        self::assertFalse($this->layout()->supports($column('column_name_giftcard', ''), []));
    }

    public function testOptionalBlocksAreAcceptedAndReportWhenTheOrderUsesThem(): void
    {
        $block = $this->createPartialMock(Template::class, ['getTemplate']);
        $block->method('getTemplate')->willReturn('Vendor_Wrapping::info.phtml');
        $layout = new StockSalesLayout($this->createStub(ConfigCondition::class), [], [], ['wrapping' => [
            'class' => $block::class, 'template' => 'Vendor_Wrapping::info.phtml', 'fields' => ['gw_id' => 'gw_id'],
        ]]);
        $pageLayout = $this->createStub(LayoutInterface::class);
        $pageLayout->method('getAllBlocks')->willReturn([$block]);
        $item = new \Magento\Framework\DataObject();
        $order = $this->createPartialMock(Order::class, ['getAllItems']);
        $order->method('getAllItems')->willReturn([$item]);

        self::assertTrue($layout->supports($this->orderLayout($block::class, 'Vendor_Wrapping::info.phtml'), []));
        self::assertTrue($layout->isOptionalBlock($block));
        self::assertFalse($layout->usesOptionalBlocks($pageLayout, $order));
        $item->setData('gw_id', 3);
        self::assertTrue($layout->usesOptionalBlocks($pageLayout, $order));
    }

    public function testDeclaredItemExtraRowsAndPairsBecomeItemNotes(): void
    {
        $row = $this->createPartialMock(Template::class, ['getTemplate', 'toHtml']);
        $row->method('getTemplate')->willReturn('Vendor_Wrapping::row.phtml');
        $pair = $this->createPartialMock(Template::class, ['getTemplate', 'toHtml']);
        $pair->method('getTemplate')->willReturn('Vendor_Wrapping::link.phtml');
        $container = $this->createPartialMock(Template::class, ['getTemplate']);
        $link = $this->createPartialMock(Template::class, ['getTemplate']);
        $link->method('getTemplate')->willReturn('Vendor_Wrapping::container.phtml');
        $layout = new StockSalesLayout($this->createStub(ConfigCondition::class), [], [], [
            'row' => [
                'class' => $row::class,
                'template' => 'Vendor_Wrapping::row.phtml',
                'rows' => ['', '', 'Price', '', 'Tax Amount']
            ],
            'pair' => ['class' => $pair::class, 'template' => 'Vendor_Wrapping::link.phtml', 'pairs' => true],
        ]);
        $page = $this->createStub(LayoutInterface::class);
        $page->method('getBlock')->willReturnMap([
            ['order_item_extra_info', $container], ['row', $row], ['link', $link], ['pair', $pair],
        ]);
        $page->method('getChildNames')->willReturnMap([
            ['order_item_extra_info', ['row', 'link']], ['row', []], ['link', ['pair']], ['pair', []],
        ]);
        $item = new \Magento\Framework\DataObject(['gw_id' => 3]);

        $row->method('toHtml')->willReturnOnConsecutiveCalls(
            '<tr><td>Gift Wrapping</td><td></td><td>$3.00</td><td></td><td>$0.00</td></tr>',
            '<tr><td>Gift Wrapping</td><td colspan="2">$3.00</td><td></td><td></td></tr>',
            '<tr><td>Gift Wrapping</td><td>$3.00</td></tr>',
        );
        $pair->method('toHtml')->willReturn('<div><span>Gift Wrapping Design</span>: QA wrap</div>');

        self::assertSame([
            ['label' => 'Gift Wrapping', 'value' => 'Price: $3.00, Tax Amount: $0.00'],
            ['label' => 'Gift Wrapping Design', 'value' => 'QA wrap'],
        ], $layout->itemExtraOptions($page, $item));
        self::assertNull($container->getData('item'));
        // A value in a column the declaration leaves unnamed, or another column count, keeps the original page.
        self::assertNull($layout->itemExtraOptions($page, $item));
        self::assertNull($layout->itemExtraOptions($page, $item));
    }

    public function testToolbarButtonsOfOtherModulesBecomeLinksOrKeepTheOriginalPage(): void
    {
        $view = $this->createStub(Container::class);
        $button = static fn (array $data): Button => (new \ReflectionClass(Button::class))
            ->newInstanceWithoutConstructor()
            ->setData($data);

        self::assertSame(
            [['label' => 'Create Returns', 'url' => 'https://example.test/admin/rma/new/order_id/1/', 'key' => '']],
            $this->translatingLayout()->navigationActions($view, $this->layoutWith([$button([
                'label' => 'Create Returns',
                'onclick' => "setLocation('https://example.test/admin/rma/new/order_id/1/')",
            ])]), [], [])
        );
        self::assertNull($this->translatingLayout()->navigationActions($view, $this->layoutWith([$button([
            'label' => 'Custom', 'onclick' => "vendorPopup('https://example.test/admin/x/')",
        ])]), [], []));
    }

    public function testButtonsOtherModulesAddToTheViewBecomeLinksOrKeepTheOriginalPage(): void
    {
        $view = $this->createStub(Container::class);
        $view->method('canRender')->willReturn(true);
        $layout = function (array $data) use ($view): LayoutInterface {
            $container = (new \ReflectionClass(ToolbarButton::class))->newInstanceWithoutConstructor();
            $container->setData(['context' => $view, 'button_item' => new ButtonItem($data)]);
            return $this->layoutWithBlocks([$container]);
        };

        self::assertSame(
            [[
                'label' => 'Vendor Action',
                'url' => 'https://example.test/admin/vendor/order/ping/id/1/',
                'key' => 'vendor'
            ]],
            $this->translatingLayout()->navigationActions($view, $layout([
                'id' => 'vendor', 'button_key' => 'vendor', 'label' => 'Vendor Action',
                'onclick' => "setLocation('https://example.test/admin/vendor/order/ping/id/1/')",
            ]), [], [])
        );
        // Magento's other navigation idioms: double quotes, and confirmSetLocation() (confirm, then GET).
        self::assertSame(
            [['label' => 'Remind', 'url' => 'https://example.test/admin/vendor/order/remind/', 'key' => 'remind']],
            $this->translatingLayout()->navigationActions($view, $layout([
                'id' => 'remind', 'button_key' => 'remind', 'label' => 'Remind',
                'onclick' => 'setLocation("https://example.test/admin/vendor/order/remind/")',
            ]), [], [])
        );
        self::assertSame(
            [[
                'label' => 'Resend', 'url' => 'https://example.test/admin/vendor/order/resend/',
                'message' => 'It\'s sent "again" & logged', 'post' => false, 'key' => 'resend',
            ]],
            $this->translatingLayout()->navigationActions($view, $layout([
                'id' => 'resend', 'button_key' => 'resend', 'label' => 'Resend',
                'onclick' => "confirmSetLocation('It\\'s sent \\u0022again\\u0022 &amp; logged', "
                    . "'https:\\/\\/example.test\\/admin\\/vendor\\/order\\/resend\\/')",
            ]), [], [])
        );
        // A script, an address that is no admin action, or a translated action whose address does not match,
        // keeps the original page.
        self::assertNull($this->translatingLayout()->navigationActions($view, $layout([
            'id' => 'vendor', 'button_key' => 'vendor', 'label' => 'Vendor', 'onclick' => 'vendorPopup()',
        ]), [], []));
        self::assertNull($this->translatingLayout()->navigationActions($view, $layout([
            'id' => 'vendor', 'button_key' => 'vendor', 'label' => 'Vendor',
            'onclick' => "confirmSetLocation('Sure?', 'https://example.test/other/')",
        ]), [], []));
        self::assertNull($this->translatingLayout()->navigationActions($view, $layout([
            'id' => 'order_invoice', 'button_key' => 'order_invoice', 'label' => 'Invoice',
            'onclick' => "setLocation('https://example.test/admin/vendor/invoice/')",
        ]), [], ['order_invoice' => ['https://example.test/admin/sales/order_invoice/start/']]));
    }

    public function testNamesTheBlockOrComponentThatKeepsTheOriginalPageForDevelopers(): void
    {
        $diagnostics = $this->createMock(FallbackDiagnostics::class);
        $diagnostics->expects(self::exactly(2))->method('record')->willReturnCallback(
            static function (string $code, array $context): void {
                self::assertContains([$code, $context], [
                    ['sales-block-unsupported', [
                        'block' => 'vendor_info', 'class' => 'Vendor\\Info\\Block\\Info',
                        'template' => 'Vendor_Info::info.phtml',
                    ]],
                    ['sales-ui-component-unsupported', ['component' => 'vendor_listing']],
                ]);
            }
        );
        $layout = new StockSalesLayout($this->createStub(ConfigCondition::class), diagnostics: $diagnostics);

        self::assertFalse($layout->supports(new \SimpleXMLElement(
            '<layout><referenceContainer name="order_additional_info"><block class="Vendor\\Info\\Block\\Info"'
            . ' name="vendor_info" template="Vendor_Info::info.phtml"/></referenceContainer></layout>'
        ), []));
        self::assertFalse($layout->supports(new \SimpleXMLElement(
            '<layout><referenceContainer name="content"><uiComponent name="vendor_listing"/></referenceContainer></layout>'
        ), []));
    }

    public function testAcceptsOtherModulesTabsInATabSlotButStillChecksTheTranslatedTabs(): void
    {
        $tabs = static fn (string $inside): \SimpleXMLElement => new \SimpleXMLElement(
            '<layout><referenceBlock name="sales_order_tabs">' . $inside . '</referenceBlock>'
            . '<block class="Magento\Sales\Block\Adminhtml\Order\View\Tabs" name="sales_order_tabs"/></layout>'
        );
        $vendorTab = '<block class="Vendor\Returns\Block\Tab" name="vendor_tab" template="Vendor_Returns::tab.phtml">'
            . '<block class="Vendor\Returns\Block\Grid" name="vendor_grid"/><uiComponent name="vendor_listing"/></block>';
        $slots = ['sales_order_tabs' => ['order_tab_info']];

        self::assertFalse($this->layout()->supports($tabs($vendorTab), []));
        self::assertTrue($this->layout()->supports($tabs($vendorTab), [], tabSlots: $slots));
        self::assertFalse($this->layout()->supports($tabs(
            '<block class="Magento\Sales\Block\Adminhtml\Order\View\Tab\Info" name="order_tab_info">'
            . '<block class="Vendor\Info\Block\Extra" name="vendor_extra" template="Vendor_Info::extra.phtml"/></block>'
        ), [], tabSlots: $slots));
        self::assertFalse($this->layout()->supports(new \SimpleXMLElement(
            '<layout><referenceContainer name="content">' . $vendorTab . '</referenceContainer></layout>'
        ), [], tabSlots: $slots));
    }

    public function testAcceptsATemplateLessButtonContributorInTheToolbarOnlyWhereButtonsAreTranslated(): void
    {
        $toolbar = static fn (string $class, string $parent = 'page.actions.toolbar'): \SimpleXMLElement =>
            new \SimpleXMLElement('<layout><referenceBlock name="' . $parent . '"><block class="' . $class . '"'
                . ' as="vendor_print_button"/></referenceBlock></layout>');

        self::assertTrue($this->layout()->supports($toolbar(ButtonContributor::class), [], toolbarButtons: true));
        self::assertFalse($this->layout()->supports($toolbar(ButtonContributor::class), []));
        // A Container that prints its own markup, or one placed outside the toolbar, keeps the original page.
        self::assertFalse($this->layout()->supports($toolbar(MarkupContributor::class), [], toolbarButtons: true));
        self::assertFalse(
            $this->layout()->supports($toolbar(ButtonContributor::class, 'content'), [], toolbarButtons: true)
        );
    }

    public function testContributedButtonsBecomeLinksOrNameTheButtonThatKeepsTheOriginalPage(): void
    {
        $url = 'https://example.test/admin/vendor/order/print/order_id/1/';
        $contributor = (new \ReflectionClass(ButtonContributor::class))->newInstanceWithoutConstructor();
        $contributor->setNameInLayout('vendor_print_block');
        $actions = $this->createPartialMock(PreparedAdminAction::class, ['toolbarLink']);
        $actions->method('toolbarLink')->willReturnCallback(
            static fn (string $link): ?array => $link === $url ? ['url' => $url, 'resource' => 'Vendor::print'] : null
        );
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(true);
        $diagnostics = $this->createMock(FallbackDiagnostics::class);
        $diagnostics->expects(self::once())->method('record')->with('sales-toolbar-button-unsupported', [
            'block' => 'vendor_print_block', 'class' => ButtonContributor::class, 'button' => 'vendor_print',
            'reason' => 'onclick',
        ]);
        $layout = new StockSalesLayout(
            $this->createStub(ConfigCondition::class),
            diagnostics: $diagnostics,
            preparedActions: $actions,
            authorization: $authorization
        );
        $view = $this->createStub(Container::class);
        $view->method('canRender')->willReturn(true);
        $button = static function (Container $context, string $onclick): ToolbarButton {
            $button = (new \ReflectionClass(ToolbarButton::class))->newInstanceWithoutConstructor();
            $button->setData(['context' => $context, 'button_item' => new ButtonItem([
                'id' => 'vendor_print', 'button_key' => 'vendor_print_button', 'region' => 'toolbar',
                'label' => 'Print', 'class' => 'print', 'onclick' => $onclick,
            ])]);
            return $button;
        };
        $page = function (array $blocks): LayoutInterface {
            $page = $this->layoutWithBlocks($blocks);
            $page->method('getParentName')->willReturn('page.actions.toolbar');
            return $page;
        };

        self::assertSame(
            [['label' => 'Print', 'url' => $url, 'key' => 'vendor_print']],
            $layout->navigationActions($view, $page([$button($contributor, "setLocation('$url')")]), [], [])
        );
        // Widget containers share one button list: a key the view pushed too is translated once, as the view's.
        self::assertSame(
            [['label' => 'Print', 'url' => $url, 'key' => 'vendor_print']],
            $layout->navigationActions($view, $page([
                $button($view, "setLocation('$url')"), $button($contributor, "setLocation('$url')"),
            ]), [], [])
        );
        self::assertNull(
            $layout->navigationActions($view, $page([$button($contributor, 'vendorPrintDialog()')]), [], [])
        );
    }

    /**
     * A layout whose button translation treats every https://example.test/admin/ URL as a signed admin action.
     */
    private function translatingLayout(): StockSalesLayout
    {
        $actions = $this->createPartialMock(PreparedAdminAction::class, ['toolbarLink']);
        $actions->method('toolbarLink')->willReturnCallback(
            static fn (string $url): ?array => str_starts_with($url, 'https://example.test/admin/')
                ? ['url' => $url, 'resource' => null] : null
        );
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(true);

        return new StockSalesLayout(
            $this->createStub(ConfigCondition::class),
            preparedActions: $actions,
            authorization: $authorization
        );
    }

    private function layoutWithBlocks(array $blocks): LayoutInterface
    {
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getAllBlocks')->willReturn($blocks);
        $layout->method('getChildBlocks')->willReturn([]);

        return $layout;
    }

    private function layoutWith(array $buttons): LayoutInterface
    {
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getAllBlocks')->willReturn([]);
        $layout->method('getChildBlocks')->willReturn($buttons);

        return $layout;
    }

    private function layout(?array $declaration = null): StockSalesLayout
    {
        $blocks = $declaration ? ['declared' => ['class' => $declaration[0], 'template' => $declaration[1]]] : [];

        return new StockSalesLayout($this->createStub(ConfigCondition::class), [], $blocks);
    }

    private function orderLayout(string $class, string $template): \SimpleXMLElement
    {
        return new \SimpleXMLElement(sprintf(
            '<layout><referenceContainer name="payment_additional_info">'
            . '<block class="%s" name="extension" template="%s"/></referenceContainer></layout>',
            $class,
            $template
        ));
    }
}
