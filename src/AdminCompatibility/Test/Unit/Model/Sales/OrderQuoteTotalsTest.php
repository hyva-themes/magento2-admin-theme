<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

use Hyva\AdminCompatibility\Model\Sales\OrderQuoteTotals;
use Magento\Framework\DataObject;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\View\LayoutInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\Address\Total;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class OrderQuoteTotalsTest extends TestCase
{
    public function testTheGrandTotalComesAfterRowsAddedBehindIt(): void
    {
        self::assertSame(['subtotal', 'grand_total'], array_column($this->totals()->prepare($this->quote([
            $this->total('subtotal', 'Subtotal', 35),
            $this->total('grand_total', 'Grand Total', 0, 'footer'),
            $this->total('customerbalance', null, null),
        ])), 'key'));
        self::assertSame(['subtotal', 'customerbalance', 'grand_total'], array_column($this->totals()->prepare($this->quote([
            $this->total('subtotal', 'Subtotal', 35),
            $this->total('grand_total', 'Grand Total', 0, 'footer'),
            $this->total('customerbalance', 'Store Credit', -35),
        ])), 'key'));
    }

    public function testADeclaredRendererGivesEachOfItsRows(): void
    {
        $layout = $this->createMock(LayoutInterface::class);
        $layout->method('createBlock')->with(OrderQuoteTotalsValuesRenderer::class)
            ->willReturn(new OrderQuoteTotalsValuesRenderer());
        $totals = new OrderQuoteTotals($this->currency(), $layout, ['giftwrapping' => OrderQuoteTotalsValuesRenderer::class]);

        self::assertSame([
            ['key' => 'subtotal', 'label' => 'Subtotal', 'value' => '$35.00'],
            ['key' => 'giftwrapping:Gift Wrapping for Order', 'label' => 'Gift Wrapping for Order', 'value' => '$3.00'],
            ['key' => 'giftwrapping:Printed Card', 'label' => 'Printed Card', 'value' => '$1.00'],
            ['key' => 'grand_total', 'label' => 'Grand Total', 'value' => '$39.00'],
        ], $totals->prepare($this->quote([
            $this->total('subtotal', 'Subtotal', 35),
            $this->total('giftwrapping', 'Gift Wrapping', null),
            $this->total('grand_total', 'Grand Total', 39, 'footer'),
        ])));
    }

    public function testARendererOfAnotherClassKeepsTheOriginalPage(): void
    {
        $layout = $this->createMock(LayoutInterface::class);
        $layout->method('createBlock')->willReturn(new DataObject());
        $totals = new OrderQuoteTotals($this->currency(), $layout, ['giftwrapping' => OrderQuoteTotalsValuesRenderer::class]);

        self::assertNull($totals->prepare($this->quote([$this->total('giftwrapping', 'Gift Wrapping', null)])));
    }

    private function totals(): OrderQuoteTotals
    {
        return new OrderQuoteTotals($this->currency(), $this->createMock(LayoutInterface::class));
    }

    private function currency(): PriceCurrencyInterface
    {
        $currency = $this->createMock(PriceCurrencyInterface::class);
        $currency->method('format')->willReturnCallback(static fn (float $value): string => '$' . number_format($value, 2));

        return $currency;
    }

    private function quote(array $totals): Quote
    {
        $address = $this->createMock(Address::class);
        $address->method('getTotals')->willReturn($totals);
        $quote = $this->createMock(Quote::class);
        $quote->method('isVirtual')->willReturn(false);
        $quote->method('getShippingAddress')->willReturn($address);

        return $quote;
    }

    private function total(string $code, ?string $title, float|int|null $value, ?string $area = null): Total
    {
        return new Total(['code' => $code, 'title' => $title, 'value' => $value, 'area' => $area], new Json());
    }
}

// phpcs:ignore PSR1.Classes.ClassDeclaration.MultipleClasses -- The totals renderer the test declares.
class OrderQuoteTotalsValuesRenderer extends DataObject
{
    public function getValues(): array
    {
        return ['Gift Wrapping for Order' => '3', 'Printed Card' => 1.0];
    }
}
