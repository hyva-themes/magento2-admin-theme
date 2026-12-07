<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

use Hyva\AdminCompatibility\Model\Grid\LegacyLayout;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\Sales\OrderQuoteGiftWrapping;
use Hyva\AdminCompatibility\Model\Sales\OrderQuotePayment;
use Hyva\AdminCompatibility\Model\Sales\OrderQuoteProducts;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\InputException;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class OrderQuoteGiftWrappingTest extends TestCase
{
    private const DESIGNS = ['value' => '', 'options' => [
        ['value' => '', 'label' => 'Please select', 'price' => ''],
        ['value' => '3', 'label' => 'QA wrap', 'price' => '$3.00'],
    ]];
    private const WRAPPING = [
        'order' => [
            'prefix' => 'giftwrapping[quote][68]', 'designs' => self::DESIGNS, 'receipt' => false,
            'card' => ['checked' => false, 'price' => '$1.00'],
        ],
        'items' => [34 => ['label' => 'QA item', 'name' => 'giftwrapping[quote_item][34][design]', 'designs' => self::DESIGNS]],
    ];

    public function testOrderOptionsPostTheOriginalFields(): void
    {
        $fields = ['design' => '3', 'allow_gift_receipt' => '1', 'add_printed_card' => '1'];
        self::assertSame(
            ['form_key' => 'key', 'giftwrapping' => ['quote' => [68 => $fields]]],
            $this->wrapping()->prepareMutation($this->request(['quote' => [68 => $fields]]))
        );
        // Unchecked boxes are left out, as the original form leaves them out.
        self::assertSame(
            ['form_key' => 'key', 'giftwrapping' => ['quote' => [68 => ['design' => '']]]],
            $this->wrapping()->prepareMutation($this->request(['quote' => [68 => ['design' => '']]]))
        );
    }

    public function testItemDesignsPostTheOriginalField(): void
    {
        self::assertSame(
            ['form_key' => 'key', 'giftwrapping' => ['quote_item' => [34 => ['design' => '3']]]],
            $this->wrapping()->prepareMutation($this->request(['quote_item' => [34 => ['design' => '3']]]))
        );
    }

    public function testOptionsMagentoDoesNotOfferAreRejected(): void
    {
        $wrapping = $this->wrapping();
        self::assertNull($wrapping->prepareMutation($this->request(['quote' => [69 => ['design' => '3']]])));
        self::assertNull($wrapping->prepareMutation($this->request(['quote' => [68 => ['allow_gift_receipt' => '1']]])));
        self::assertNull($wrapping->prepareMutation($this->request(['quote' => [68 => ['design' => '3', 'gift_message' => '1']]])));
        self::assertNull($wrapping->prepareMutation($this->request(['quote_item' => [35 => ['design' => '3']]])));
        self::assertNull($wrapping->prepareMutation($this->request(['quote_item' => [34 => ['design' => '3', 'price' => '0']]])));
        self::assertNull($wrapping->prepareMutation($this->request(['quote' => [68 => ['design' => '3']], 'quote_item' => [34 => ['design' => '3']]])));

        $noCard = self::WRAPPING;
        $noCard['order']['card'] = null;
        self::assertNull($this->wrapping($noCard)->prepareMutation(
            $this->request(['quote' => [68 => ['design' => '3', 'add_printed_card' => '1']]])
        ));
        self::assertNull($this->wrapping(null)->prepareMutation($this->request(['quote' => [68 => ['design' => '3']]])));
    }

    public function testAnUnknownDesignIsAnInputError(): void
    {
        $this->expectException(InputException::class);
        $this->wrapping()->prepareMutation($this->request(['quote_item' => [34 => ['design' => '9']]]));
    }

    public function testACheckboxValueOtherThanOneIsAnInputError(): void
    {
        $this->expectException(InputException::class);
        $this->wrapping()->prepareMutation($this->request(['quote' => [68 => ['design' => '3', 'allow_gift_receipt' => 'on']]]));
    }

    public function testTheOrderSubmissionCarriesTheSavedOrderOptions(): void
    {
        $wrapping = self::WRAPPING;
        $wrapping['order']['designs']['value'] = '3';
        $wrapping['order']['receipt'] = true;
        $wrapping['order']['card']['checked'] = true;
        self::assertSame(
            ['giftwrapping' => ['quote' => [68 => ['design' => '3', 'allow_gift_receipt' => '1', 'add_printed_card' => '1']]]],
            $this->wrapping()->submission($wrapping)
        );
        self::assertSame(
            ['giftwrapping' => ['quote' => [68 => ['design' => '']]]],
            $this->wrapping()->submission(self::WRAPPING)
        );
        self::assertSame([], $this->wrapping()->submission(['items' => self::WRAPPING['items']]));
    }

    private function wrapping(?array $offer = self::WRAPPING): OrderQuoteGiftWrapping
    {
        $context = $this->createMock(OrderQuoteProducts::class);
        $context->method('checkedPost')->willReturnCallback(static fn (Http $request): array => $request->getPostValue());
        $quote = $this->createMock(Quote::class);
        $quote->method('getId')->willReturn(68);
        $payment = $this->createMock(OrderQuotePayment::class);
        $payment->method('getQuote')->willReturn($quote);
        $design = $this->createMock(DesignInterface::class);
        $design->method('getDesignTheme')->willReturn($this->createMock(ThemeInterface::class));
        $wrapping = $this->getMockBuilder(OrderQuoteGiftWrapping::class)
            ->setConstructorArgs([
                $context,
                $payment,
                $design,
                $this->createMock(ProcessorFactory::class),
                $this->createMock(LegacyLayoutFactory::class),
                $this->createMock(FallbackDiagnostics::class),
            ])
            ->onlyMethods(['prepare', 'layout'])
            ->getMock();
        $wrapping->method('layout')->willReturn($this->createMock(LegacyLayout::class));
        $wrapping->method('prepare')->willReturn($offer);

        return $wrapping;
    }

    private function request(array $giftwrapping): Http
    {
        $request = $this->createMock(Http::class);
        $request->method('getPostValue')->willReturn([
            OrderQuoteProducts::TOKEN => 'token', 'form_key' => 'key', 'operation' => OrderQuoteGiftWrapping::OPERATION,
            'giftwrapping' => $giftwrapping,
        ]);

        return $request;
    }
}
