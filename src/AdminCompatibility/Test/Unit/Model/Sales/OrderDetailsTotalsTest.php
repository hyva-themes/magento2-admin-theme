<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

use Hyva\AdminCompatibility\Model\Sales\OrderDetails;
use Hyva\AdminCompatibility\Model\Sales\StockSalesItem;
use Magento\Sales\Block\Adminhtml\Order\Totals\Item as TotalsItem;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class OrderDetailsTotalsTest extends TestCase
{
    public function testReadsTotalsRowsOfOtherModules(): void
    {
        $rows = $this->rows('giftcardaccount', '
            <tr><td class="label">Gift Card (QA-CODE)</td><td><span class="price">-$10.00</span></td></tr>
            <tr><td class="label">Gift Card (QA-OTHER)</td><td><strong><span class="price">-$5.00</span></strong><br/>[-€4.50]</td></tr>');

        self::assertSame([
            ['code' => 'giftcardaccount', 'label' => 'Gift Card (QA-CODE)', 'value' => '-$10.00', 'amount' => 0.0, 'strong' => false],
            ['code' => 'giftcardaccount-1', 'label' => 'Gift Card (QA-OTHER)', 'value' => "-$5.00\n[-€4.50]", 'amount' => 0.0, 'strong' => true],
        ], $rows);
    }

    public function testATotalsRowThatPrintsNothingAddsNoRow(): void
    {
        self::assertSame([], $this->rows('customerbalance', "\n  \n"));
    }

    public function testRowsWithControlsOrOtherMarkupKeepTheOriginalPage(): void
    {
        self::assertNull($this->rows('customerbalance', '<tr><td class="label">Refund to Store Credit</td>'
            . '<td><input type="text" name="creditmemo[refund_customerbalance]"/></td></tr>'));
        self::assertNull($this->rows('reward', '<tr><td>Reward points</td><td>10</td><td>extra</td></tr>'));
        self::assertNull($this->rows('reward', '<div>Reward points</div>'));
        self::assertNull($this->rows('reward', '<tr><td></td><td>$1.00</td></tr>'));
    }

    public function testALabelMayCarryANoteParagraph(): void
    {
        $rows = $this->rows('giftcardaccount', '<tr><td class="label">Gift Cards<p><small>Amount can be returned to'
            . ' Store Credit.</small></p></td><td><span class="price">$30.00</span></td></tr>');

        self::assertSame("Gift Cards\nAmount can be returned to Store Credit.", $rows[0]['label'] ?? null);
        self::assertNull($this->rows('giftcardaccount', '<tr><td>Gift Cards</td><td><p>$30.00</p></td></tr>'));
        self::assertNull($this->rows('giftcardaccount', '<tr><td>Gift Cards<div>note</div></td><td>$30.00</td></tr>'));
    }

    private function rows(string $code, string $html): ?array
    {
        $details = (new \ReflectionClass(OrderDetails::class))->newInstanceWithoutConstructor();
        (fn () => $this->salesItem = new StockSalesItem())->call($details);
        $item = $this->createPartialMock(TotalsItem::class, ['toHtml']);
        $item->method('toHtml')->willReturn($html);

        return (new \ReflectionMethod(OrderDetails::class, 'blockTotals'))->invoke($details, $item, $code);
    }
}
