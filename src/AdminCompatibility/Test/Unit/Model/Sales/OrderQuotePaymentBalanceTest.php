<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\Sales\OrderQuotePayment;
use Hyva\AdminCompatibility\Model\Sales\OrderQuoteProducts;
use Hyva\AdminCompatibility\Model\Sales\OrderQuoteShipping;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Framework\App\Request\Http;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class OrderQuotePaymentBalanceTest extends TestCase
{
    // The markup Magento_CustomerBalance::sales/order/create/payment.phtml prints.
    private const STORE_CREDIT = <<<'HTML'
        <div class="admin__field admin__field-option">
            <input id="p_method_use_customerbalance" value="1" class="admin__control-checkbox"
                   name="payment[use_customer_balance]" type="checkbox" title="Store Credit" checked
                   data-mage-init='{"Magento_CustomerBalance/js/payment": {}}'/>
            <label class="admin__field-label" for="p_method_use_customerbalance">
                Use Store Credit (<span class="price">$180.00</span> available)
            </label>
        </div>
        <script>require(['jquery'], function () {});</script>
        HTML;

    public function testTheStockCheckboxGivesTheFieldLabelAndState(): void
    {
        self::assertSame(
            ['field' => 'use_customer_balance', 'label' => 'Use Store Credit ($180.00 available)', 'checked' => true],
            $this->payment()->balanceControl(self::STORE_CREDIT, 'use_customer_balance')
        );
        self::assertFalse(
            $this->payment()->balanceControl(str_replace(' checked', '', self::STORE_CREDIT), 'use_customer_balance')['checked']
        );
    }

    public function testTheStockRewardPointsCheckboxIsRead(): void
    {
        $html = <<<'HTML'
            <div class="admin__field admin__field-option">
                <input id="p_method_use_reward_points" class="admin__control-checkbox" value="1"
                       name="payment[use_reward_points]" type="checkbox" />
                <label class="admin__field-label" for="p_method_use_reward_points">
                    Use your reward points; 500 Reward points (<span class="price">$50.00</span>) are available.
                </label>
                <script>require(['jquery', 'domReady!'], function ($) {});</script>
            </div>
            HTML;

        self::assertSame(
            ['field' => 'use_reward_points', 'label' => 'Use your reward points; 500 Reward points ($50.00) are available.', 'checked' => false],
            $this->payment()->balanceControl($html, 'use_reward_points')
        );
    }

    public function testMagentoHidingTheControlOffersNothing(): void
    {
        self::assertSame([], $this->payment()->balanceControl("  \n ", 'use_customer_balance'));
    }

    public function testMarkupOtherThanOneLabelledCheckboxIsRejected(): void
    {
        $payment = $this->payment();
        self::assertNull($payment->balanceControl(self::STORE_CREDIT, 'use_reward_points'));
        self::assertNull($payment->balanceControl(str_replace('value="1"', 'value="yes"', self::STORE_CREDIT), 'use_customer_balance'));
        self::assertNull($payment->balanceControl(str_replace('type="checkbox"', 'type="radio"', self::STORE_CREDIT), 'use_customer_balance'));
        self::assertNull($payment->balanceControl(
            str_replace('for="p_method_use_customerbalance"', 'for="other"', self::STORE_CREDIT),
            'use_customer_balance'
        ));
        self::assertNull($payment->balanceControl(
            self::STORE_CREDIT . '<input name="payment[extra]" type="text">',
            'use_customer_balance'
        ));
        self::assertNull($payment->balanceControl(
            self::STORE_CREDIT . '<a href="#">Manage</a>',
            'use_customer_balance'
        ));
    }

    public function testABalanceMutationPostsMagentosOwnField(): void
    {
        $offered = [['field' => 'use_customer_balance', 'label' => 'Use Store Credit', 'checked' => false]];
        self::assertSame(
            ['form_key' => 'key', 'payment' => ['use_customer_balance' => '1']],
            $this->payment($offered)->prepareMutation($this->request(['use_customer_balance' => '1']))
        );
        self::assertSame(
            ['form_key' => 'key', 'payment' => ['use_customer_balance' => '0']],
            $this->payment($offered)->prepareMutation($this->request(['use_customer_balance' => '0']))
        );
    }

    public function testABalanceMagentoDoesNotOfferCannotBeUsed(): void
    {
        $offered = [['field' => 'use_customer_balance', 'label' => 'Use Store Credit', 'checked' => false]];
        self::assertNull($this->payment($offered)->prepareMutation($this->request(['use_reward_points' => '1'])));
        self::assertNull($this->payment($offered)->prepareMutation($this->request(['use_customer_balance' => '2'])));
        self::assertNull($this->payment($offered)->prepareMutation(
            $this->request(['use_customer_balance' => '1', 'use_reward_points' => '1'])
        ));
        self::assertNull($this->payment($offered)->prepareMutation(
            $this->request(['use_customer_balance' => '1'], ['method' => 'checkmo'])
        ));
        self::assertNull($this->payment([])->prepareMutation($this->request(['use_customer_balance' => '1'])));
    }

    private function payment(array $balances = []): OrderQuotePayment
    {
        $context = $this->createMock(OrderQuoteProducts::class);
        $context->method('checkedPost')->willReturnCallback(static fn (Http $request): array => $request->getPostValue());
        $design = $this->createMock(DesignInterface::class);
        $design->method('getDesignTheme')->willReturn($this->createMock(ThemeInterface::class));
        $payment = $this->getMockBuilder(OrderQuotePayment::class)
            ->setConstructorArgs([
                $context,
                $this->createMock(OrderQuoteShipping::class),
                $this->createMock(StoreManagerInterface::class),
                $design,
                $this->createMock(ProcessorFactory::class),
                $this->createMock(LegacyLayoutFactory::class),
                $this->createMock(FallbackDiagnostics::class),
            ])
            ->onlyMethods(['getQuote', 'methods'])
            ->getMock();
        $payment->method('getQuote')->willReturn($this->createMock(Quote::class));
        $payment->method('methods')->willReturn(['methods' => [], 'balances' => $balances]);

        return $payment;
    }

    private function request(array $payment, array $extra = []): Http
    {
        $request = $this->createMock(Http::class);
        $request->method('getPostValue')->willReturn([
            OrderQuoteProducts::TOKEN => 'token', 'form_key' => 'key', 'operation' => OrderQuotePayment::USE_BALANCE,
            'payment' => $payment,
        ] + $extra);

        return $request;
    }
}
