<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\Sales\OrderQuoteProducts;
use Hyva\AdminCompatibility\Model\Sales\OrderQuoteSku;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Laminas\Stdlib\Parameters;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\InputException;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\LayoutInterface;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class OrderQuoteSkuTest extends TestCase
{
    public function testWithoutTheSkuAreaThereIsNothingToOffer(): void
    {
        $layout = $this->createMock(LayoutInterface::class);
        $layout->method('getBlock')->willReturn(false);

        self::assertSame([], $this->sku()->inspect($layout));
    }

    public function testAnotherBlockInTheSkuAreaKeepsTheOriginalPage(): void
    {
        $layout = $this->createMock(LayoutInterface::class);
        $other = $this->createMock(Template::class);
        $layout->method('getBlock')->willReturnMap([['additional_area', $other], ['errors', false]]);

        self::assertNull($this->sku()->inspect($layout));
    }

    public function testPostsMagentoAddBySkuFieldsAndAddsRepeatedSkus(): void
    {
        $payload = $this->sku()->prepareMutation($this->request([
            ['sku' => ' QA-SKU ', 'qty' => '2'],
            ['sku' => '', 'qty' => ''],
            ['sku' => 'QA-SKU', 'qty' => '1.5'],
            ['sku' => 'QA-OTHER', 'qty' => '1'],
        ]));

        self::assertSame([
            'form_key' => 'key',
            'add_by_sku' => ['QA-SKU' => ['qty' => '3.5'], 'QA-OTHER' => ['qty' => '1']],
        ], $payload);
    }

    public function testRejectsAMissingQuantity(): void
    {
        $this->expectException(InputException::class);
        $this->sku()->prepareMutation($this->request([['sku' => 'QA-SKU', 'qty' => '']]));
    }

    public function testRejectsAnEmptyForm(): void
    {
        $this->expectException(InputException::class);
        $this->sku()->prepareMutation($this->request([['sku' => '', 'qty' => '']]));
    }

    public function testRejectsUnknownFields(): void
    {
        self::assertNull($this->sku()->prepareMutation($this->request([['sku' => 'QA-SKU', 'qty' => '1', 'price' => '0']])));
        self::assertNull($this->sku()->prepareMutation($this->request([['sku' => 'QA-SKU', 'qty' => '1']], ['item' => []])));
    }

    public function testTheFormMustBeOffered(): void
    {
        self::assertNull($this->sku(null)->prepareMutation($this->request([['sku' => 'QA-SKU', 'qty' => '1']])));
        self::assertNull($this->sku([])->prepareMutation($this->request([['sku' => 'QA-SKU', 'qty' => '1']])));
    }

    private function sku(?array $offer = ['title' => 'Add to Order by SKU']): OrderQuoteSku
    {
        $context = $this->createMock(OrderQuoteProducts::class);
        $context->method('checkedPost')->willReturnCallback(static fn (Http $request): array => $request->getPostValue());
        $context->method('getQuote')->willReturn($this->createMock(Quote::class));
        $sku = $this->getMockBuilder(OrderQuoteSku::class)
            ->setConstructorArgs([
                $context,
                $this->createMock(ProcessorFactory::class),
                $this->createMock(LegacyLayoutFactory::class),
                $this->design(),
                $this->createMock(FallbackDiagnostics::class),
            ])
            ->onlyMethods(['prepare'])
            ->getMock();
        $sku->method('prepare')->willReturn($offer);

        return $sku;
    }

    private function request(array $rows, array $extra = []): Http
    {
        $request = $this->createMock(Http::class);
        $request->method('getPostValue')->willReturn([
            OrderQuoteProducts::TOKEN => 'token', 'form_key' => 'key', 'operation' => 'add_by_sku', 'sku_rows' => $rows,
        ] + $extra);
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
