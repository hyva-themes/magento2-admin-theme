<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

use Hyva\AdminCompatibility\Model\Sales\OrderQuotePrice;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use Magento\Sales\Block\Adminhtml\Order\Create\Items\Grid;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class OrderQuotePriceItemControlTest extends TestCase
{
    private const TEMPLATE = 'Magento_GiftCardAccount::sales/order/create/items.phtml';

    public function testReturnsADeclaredControl(): void
    {
        $block = $this->block(self::TEMPLATE);

        self::assertSame($block, $this->price()->itemControl($this->grid($block), 'giftcardaccount'));
    }

    public function testRejectsAnUndeclaredTemplateChildrenOrName(): void
    {
        self::assertNull($this->price()->itemControl($this->grid($this->block('Vendor_Module::other.phtml')), 'giftcardaccount'));
        self::assertNull($this->price()->itemControl($this->grid($this->block(self::TEMPLATE), ['child']), 'giftcardaccount'));
        self::assertNull($this->price()->itemControl($this->grid($this->block(self::TEMPLATE)), 'other'));
    }

    private function price(): OrderQuotePrice
    {
        $price = (new \ReflectionClass(OrderQuotePrice::class))->newInstanceWithoutConstructor();
        $controls = ['giftcardaccount' => ['class' => Template::class, 'template' => self::TEMPLATE]];
        (fn () => $this->itemControls = $controls)->call($price);

        return $price;
    }

    private function block(string $template): Template
    {
        $block = (new \ReflectionClass(Template::class))->newInstanceWithoutConstructor();
        (fn () => [$this->_template = $template, $this->_nameInLayout = 'giftcardaccount'])->call($block);

        return $block;
    }

    private function grid(Template $block, array $children = []): Grid
    {
        $layout = $this->createMock(LayoutInterface::class);
        $layout->method('getChildNames')->willReturn($children);
        $grid = $this->createMock(Grid::class);
        $grid->method('getChildBlock')->willReturnCallback(static fn (string $name) => $name === 'giftcardaccount' ? $block : false);
        $grid->method('getLayout')->willReturn($layout);

        return $grid;
    }
}
