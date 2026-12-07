<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

use Hyva\AdminCompatibility\Model\Sales\OrderQuoteCoupon;
use Hyva\AdminCompatibility\Model\Sales\OrderQuotePrice;
use Hyva\AdminCompatibility\Model\Sales\OrderQuoteProducts;
use Laminas\Stdlib\Parameters;
use Magento\Framework\App\Request\Http;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Quote\Model\Quote;
use Magento\Sales\Block\Adminhtml\Order\Create\Items\Grid;
use Magento\SalesRule\Model\Quote\GetCouponCodes;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class OrderQuoteCouponTest extends TestCase
{
    private const MULTIPLE = ['visible' => true, 'code' => 'QA-ONE', 'maxLength' => 255, 'multiple' => true, 'codes' => ['QA-ONE', 'QA-TWO']];
    private const SINGLE = ['visible' => true, 'code' => 'QA-ONE', 'maxLength' => 255, 'multiple' => false, 'codes' => ['QA-ONE']];

    public function testMultipleCouponsAppendAnotherCode(): void
    {
        self::assertSame(
            ['form_key' => 'key', 'reset_shipping' => '1', 'order' => ['coupon' => ['code' => 'QA-THREE', 'append' => 'QA-THREE']]],
            $this->coupon(self::MULTIPLE)->prepareMutation($this->request('apply_coupon', 'QA-THREE'))
        );
    }

    public function testMultipleCouponsRemoveOneAppliedCode(): void
    {
        self::assertSame(
            ['form_key' => 'key', 'reset_shipping' => '1', 'order' => ['coupon' => ['code' => '', 'remove' => 'QA-TWO']]],
            $this->coupon(self::MULTIPLE)->prepareMutation($this->request('remove_coupon', 'QA-TWO'))
        );
        self::assertNull($this->coupon(self::MULTIPLE)->prepareMutation($this->request('remove_coupon', 'QA-OTHER')));
    }

    public function testASingleCouponMustBeRemovedBeforeAnotherIsApplied(): void
    {
        self::assertNull($this->coupon(self::SINGLE)->prepareMutation($this->request('apply_coupon', 'QA-THREE')));
        self::assertSame(
            ['form_key' => 'key', 'reset_shipping' => '1', 'order' => ['coupon' => ['code' => '', 'append' => '']]],
            $this->coupon(self::SINGLE)->prepareMutation($this->request('remove_coupon', 'QA-ONE'))
        );
    }

    private function coupon(array $state): OrderQuoteCoupon
    {
        $context = $this->createMock(OrderQuoteProducts::class);
        $context->method('checkedPost')->willReturnCallback(static fn (Http $request): array => $request->getPostValue());
        $context->method('getQuote')->willReturn($this->createMock(Quote::class));
        $prices = $this->createMock(OrderQuotePrice::class);
        $prices->method('grid')->willReturn($this->createMock(Grid::class));
        $coupon = $this->getMockBuilder(OrderQuoteCoupon::class)
            ->setConstructorArgs([
                $context, $prices, $this->createMock(GetCouponCodes::class), $this->design(),
            ])
            ->onlyMethods(['prepare'])
            ->getMock();
        $coupon->method('prepare')->willReturn($state);

        return $coupon;
    }

    private function request(string $operation, string $code): Http
    {
        $request = $this->createMock(Http::class);
        $request->method('getPostValue')->willReturn([
            OrderQuoteProducts::TOKEN => 'token', 'form_key' => 'key', 'operation' => $operation, 'coupon_code' => $code,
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
