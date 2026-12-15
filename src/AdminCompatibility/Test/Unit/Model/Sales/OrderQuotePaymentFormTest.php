<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\Sales\OrderQuotePayment;
use Hyva\AdminCompatibility\Model\Sales\OrderQuoteProducts;
use Hyva\AdminCompatibility\Model\Sales\OrderQuoteShipping;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\LayoutInterface;
use Magento\OfflinePayments\Block\Form\Purchaseorder;
use Magento\Payment\Block\Form;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class OrderQuotePaymentFormTest extends TestCase
{
    public function testOffersAMethodWhoseFormIsMagentosEmptyStockForm(): void
    {
        // Hyvä POS's pos_cash and other AbstractMethod models without a form of their own get this block.
        $form = (new ObjectManager($this))->getObject(Form::class);
        $form->setNameInLayout('payment.method.pos_cash');

        self::assertSame('', $form->toHtml());
        self::assertTrue($this->payment()->printsNoForm($form, $this->layout()));
        self::assertFalse($this->payment()->printsNoForm($form, $this->layout(['vendor.child'])));
    }

    public function testKeepsTheOriginalPageForAFormOfItsOwn(): void
    {
        $payment = $this->payment();
        $templated = (new ObjectManager($this))->getObject(Form::class);
        $templated->setTemplate('Vendor_Pay::form.phtml');
        $purchaseOrder = $this->getMockBuilder(Purchaseorder::class)->disableOriginalConstructor()
            ->onlyMethods(['getTemplate', 'toHtml'])->getMock();
        $purchaseOrder->method('getTemplate')->willReturn('');
        $purchaseOrder->method('toHtml')->willReturn('');

        self::assertFalse($payment->printsNoForm(null, $this->layout()));
        self::assertFalse($payment->printsNoForm($templated, $this->layout()));
        self::assertFalse($payment->printsNoForm($purchaseOrder, $this->layout()));
    }

    private function payment(): OrderQuotePayment
    {
        return new OrderQuotePayment(
            $this->createStub(OrderQuoteProducts::class),
            $this->createStub(OrderQuoteShipping::class),
            $this->createStub(StoreManagerInterface::class),
            $this->createStub(DesignInterface::class),
            $this->createStub(ProcessorFactory::class),
            $this->createStub(LegacyLayoutFactory::class),
            $this->createStub(FallbackDiagnostics::class)
        );
    }

    private function layout(array $children = []): LayoutInterface
    {
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getChildNames')->willReturn($children);

        return $layout;
    }
}
