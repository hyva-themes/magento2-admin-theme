<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

use Hyva\AdminCompatibility\Model\Sales\StockSalesLayout;
use Magento\Backend\Block\Widget\Button;
use Magento\Backend\Block\Widget\Container;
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
        self::assertFalse($layout->supports($this->orderLayout('Vendor\Module\Block\Other', self::BRAINTREE_TEMPLATE), []));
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

    public function testToolbarButtonsOfOtherModulesBecomeLinksOrKeepTheOriginalPage(): void
    {
        $view = $this->createStub(Container::class);
        $button = static fn (array $data): Button => (new \ReflectionClass(Button::class))->newInstanceWithoutConstructor()
            ->setData($data);

        self::assertSame(
            [['label' => 'Create Returns', 'url' => 'https://example.test/admin/rma/new/order_id/1/']],
            $this->layout()->navigationActions($view, $this->layoutWith([$button([
                'label' => 'Create Returns', 'onclick' => "setLocation('https://example.test/admin/rma/new/order_id/1/')",
            ])]), [], [])
        );
        self::assertNull($this->layout()->navigationActions($view, $this->layoutWith([$button([
            'label' => 'Custom', 'onclick' => "confirmSetLocation('Sure?', 'https://example.test/admin/x/')",
        ])]), [], []));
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
