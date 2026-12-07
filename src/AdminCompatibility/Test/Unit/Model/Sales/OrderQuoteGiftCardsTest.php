<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

use Hyva\AdminCompatibility\Model\Sales\OrderQuoteGiftCards;
use Hyva\AdminCompatibility\Model\Sales\OrderQuotePrice;
use Hyva\AdminCompatibility\Model\Sales\OrderQuoteProducts;
use Laminas\Stdlib\Parameters;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\InputException;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Quote\Model\Quote;
use Magento\Sales\Block\Adminhtml\Order\Create\Items\Grid;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class OrderQuoteGiftCardsTest extends TestCase
{
    public function testAddsACodeWithMagentoField(): void
    {
        self::assertSame(
            ['form_key' => 'key', 'giftcard_add' => 'QA-NEW'],
            $this->cards()->prepareMutation($this->request('apply_gift_card', ' QA-NEW '))
        );
    }

    public function testRemovesOnlyAnAppliedCode(): void
    {
        self::assertSame(
            ['form_key' => 'key', 'giftcard_remove' => 'QA-APPLIED'],
            $this->cards()->prepareMutation($this->request('remove_gift_card', 'QA-APPLIED'))
        );
        self::assertNull($this->cards()->prepareMutation($this->request('remove_gift_card', 'QA-OTHER')));
    }

    public function testRejectsAnEmptyCode(): void
    {
        $this->expectException(InputException::class);
        $this->cards()->prepareMutation($this->request('apply_gift_card', '  '));
    }

    public function testNothingChangesWhenTheGridDoesNotOfferGiftCards(): void
    {
        self::assertNull($this->cards(null)->prepareMutation($this->request('apply_gift_card', 'QA-NEW')));
    }

    private function cards(?array $state = ['codes' => ['QA-APPLIED'], 'maxLength' => 255]): OrderQuoteGiftCards
    {
        $context = $this->createMock(OrderQuoteProducts::class);
        $context->method('checkedPost')->willReturnCallback(static fn (Http $request): array => $request->getPostValue());
        $context->method('getQuote')->willReturn($this->createMock(Quote::class));
        $prices = $this->createMock(OrderQuotePrice::class);
        $prices->method('grid')->willReturn($this->createMock(Grid::class));
        $cards = $this->getMockBuilder(OrderQuoteGiftCards::class)
            ->setConstructorArgs([$context, $prices, $this->design()])
            ->onlyMethods(['prepare'])
            ->getMock();
        $cards->method('prepare')->willReturn($state);

        return $cards;
    }

    private function request(string $operation, string $code): Http
    {
        $request = $this->createMock(Http::class);
        $request->method('getPostValue')->willReturn([
            OrderQuoteProducts::TOKEN => 'token', 'form_key' => 'key', 'operation' => $operation, 'giftcard_code' => $code,
        ]);
        $request->method('getFiles')->willReturn(new Parameters());

        return $request;
    }

    private function design(): DesignInterface
    {
        $design = $this->createMock(DesignInterface::class);
        $design->method('getDesignTheme')->willReturn($this->createMock(ThemeInterface::class));

        return $design;
    }
}
