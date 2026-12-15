<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

use Hyva\AdminCompatibility\Model\Csp\NativeInlineScripts;
use Hyva\AdminCompatibility\Model\Sales\BundleDocumentItems;
use Hyva\AdminCompatibility\Model\Sales\BundleFinancialDraft;
use Hyva\AdminCompatibility\Model\Sales\DocumentDetails;
use Hyva\AdminCompatibility\Model\Sales\DocumentDraft;
use Hyva\AdminCompatibility\Model\Sales\OrderDetails;
use Hyva\AdminCompatibility\Model\Sales\PlainBlockMarkup;
use Hyva\AdminCompatibility\Model\Sales\ShipmentPackaging;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use Magento\Sales\Block\Adminhtml\Order\Invoice\Create\Form as InvoiceForm;
use Magento\Shipping\Block\Adminhtml\Create\Form as ShipmentForm;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class DocumentDraftSubmitBlocksTest extends TestCase
{
    public function testPrintsPlainMarkupInPlaceAndLeavesOutEmptyBlocks(): void
    {
        $diagnostics = $this->createMock(FallbackDiagnostics::class);
        $diagnostics->expects(self::never())->method('record');
        $layout = $this->layout([
            'submit_before' => ['vendor.notice' => '<p class="message">Note</p>', 'vendor.empty' => "  \n"],
            'submit_after' => ['vendor.after' => '<strong>After</strong>'],
        ]);

        self::assertSame([
            'submit_before' => ['vendor.notice' => '<p class="message">Note</p>'],
            'submit_after' => ['vendor.after' => '<strong>After</strong>'],
        ], $this->draft($diagnostics)->submitBlocks($layout));
    }

    public function testPrintsMolliesWarningWithItsScriptAllowedByHashOnTheShipmentForm(): void
    {
        $diagnostics = $this->createMock(FallbackDiagnostics::class);
        $diagnostics->expects(self::never())->method('record');
        $html = '<div class="mollie-manual-capture-warning message message-warning">Check the items.</div>'
            . "\n\n<script>" . SelfContainedScriptTest::MOLLIE . '</script>';
        $layout = $this->layout(['submit_before' => ['mollie.payment.hold.warning' => $html]], form: ShipmentForm::class);
        $scripts = new NativeInlineScripts();

        self::assertSame(
            ['submit_before' => ['mollie.payment.hold.warning' => $html]],
            $this->draft($diagnostics, scripts: $scripts)->submitBlocks($layout)
        );
        self::assertSame(
            [base64_encode(hash('sha256', SelfContainedScriptTest::MOLLIE, true)) => 'sha256'],
            $scripts->hashes()
        );
    }

    public function testPrintsBothMollieBlocksForAMollieOrderThatCapturesOnShipment(): void
    {
        // For such an order Mollie's PartialCaptureNotSupportedNotice also prints (plain markup); for others it is ''.
        $notice = '<div class="mollie-partial-capture-not-supported message message-notice notice">'
            . 'Please note: Klarna does not support partial captures.</div>';
        $warning = '<div class="mollie-manual-capture-warning message message-warning">Check the items.</div>'
            . '<script>' . SelfContainedScriptTest::MOLLIE . '</script>';
        $layout = $this->layout(['submit_before' => [
            'mollie.payment.hold.warning' => $warning,
            'mollie.partial.capture.not.supported' => $notice,
        ]], form: ShipmentForm::class);
        $scripts = new NativeInlineScripts();

        self::assertSame(
            ['submit_before' => ['mollie.payment.hold.warning' => $warning, 'mollie.partial.capture.not.supported' => $notice]],
            $this->draft($this->createStub(FallbackDiagnostics::class), scripts: $scripts)->submitBlocks($layout)
        );
        self::assertCount(1, $scripts->hashes());
    }

    public function testKeepsTheOriginalPageForAScriptThatAddressesAnotherFormsHooks(): void
    {
        $diagnostics = $this->createMock(FallbackDiagnostics::class);
        $diagnostics->expects(self::once())->method('record')->with(
            'document-submit-block-unsupported',
            ['block' => 'mollie.payment.hold.warning', 'needs' => 'script-target', 'detail' => '.qty-item']
        );
        $html = '<div class="mollie-manual-capture-warning">Check the items.</div>'
            . '<script>' . SelfContainedScriptTest::MOLLIE . '</script>';
        $layout = $this->layout(['submit_before' => ['mollie.payment.hold.warning' => $html]], form: InvoiceForm::class);
        $scripts = new NativeInlineScripts();

        self::assertNull($this->draft($diagnostics, scripts: $scripts)->submitBlocks($layout));
        self::assertSame([], $scripts->hashes());
    }

    public function testKeepsTheOriginalPageForABlockThatNeedsMagentosScriptRuntime(): void
    {
        $diagnostics = $this->createMock(FallbackDiagnostics::class);
        $diagnostics->expects(self::once())->method('record')->with(
            'document-submit-block-unsupported',
            ['block' => 'vendor.warning', 'needs' => 'script-runtime', 'detail' => 'require']
        );
        $layout = $this->layout(['submit_before' => [
            'vendor.notice' => '<p>Note</p><script>document.querySelector(".qty-item")</script>',
            'vendor.warning' => '<div class="warning">Partial</div><script>require(["jquery"], () => {});</script>',
        ]], form: ShipmentForm::class);
        $scripts = new NativeInlineScripts();

        self::assertNull($this->draft($diagnostics, scripts: $scripts)->submitBlocks($layout));
        // Nothing is allowed unless every block prints, not even the first block's self-contained script.
        self::assertSame([], $scripts->hashes());
    }

    public function testKeepsTheOriginalPageForAScriptWhenThePolicyCannotAllowIt(): void
    {
        $diagnostics = $this->createMock(FallbackDiagnostics::class);
        $diagnostics->expects(self::once())->method('record')->with(
            'document-submit-block-unsupported',
            ['needs' => 'script-policy']
        );
        $layout = $this->layout(['submit_before' => ['vendor.notice' => '<p>Note</p><script>go()</script>']]);

        self::assertNull($this->draft($diagnostics)->submitBlocks($layout));
    }

    public function testPrintsADeclaredNativeBlockAsItIs(): void
    {
        $html = '<div data-vendor-warning hidden>Partial</div><script src="https://example.test/w.js"></script>';
        $layout = $this->layout(['submit_before' => ['vendor.warning' => $html]]);

        self::assertSame(
            ['submit_before' => ['vendor.warning' => $html]],
            $this->draft($this->createStub(FallbackDiagnostics::class), native: true)->submitBlocks($layout)
        );
    }

    public function testAllowsTheInlineScriptsOfADeclaredNativeBlock(): void
    {
        $html = '<div data-vendor-warning>Partial</div><script>window.vendorWarning()</script>';
        $layout = $this->layout(['submit_before' => ['vendor.warning' => $html]]);
        $scripts = new NativeInlineScripts();

        $this->draft($this->createStub(FallbackDiagnostics::class), native: true, scripts: $scripts)
            ->submitBlocks($layout);

        self::assertSame(
            [base64_encode(hash('sha256', 'window.vendorWarning()', true)) => 'sha256'],
            $scripts->hashes()
        );
    }

    public function testKeepsTheOriginalPageForAContainer(): void
    {
        $diagnostics = $this->createMock(FallbackDiagnostics::class);
        $diagnostics->expects(self::once())->method('record')->with(
            'document-submit-block-unsupported',
            ['block' => 'vendor.container', 'needs' => 'container']
        );
        $layout = $this->layout(['submit_after' => ['vendor.container' => '']], containers: ['vendor.container']);

        self::assertNull($this->draft($diagnostics)->submitBlocks($layout));
    }

    public function testLeavesDeclaredControlsToTheirOwnTranslation(): void
    {
        $layout = $this->layout(['submit_before' => ['vendor.control' => '<input name="creditmemo[x]">']]);
        $draft = $this->draft(
            $this->createStub(FallbackDiagnostics::class),
            ['vendor.control' => ['class' => \stdClass::class, 'visible' => 'isVisible']]
        );

        self::assertSame([], $draft->submitBlocks($layout));
    }

    private function draft(
        FallbackDiagnostics $diagnostics,
        array $controls = [],
        bool $native = false,
        ?NativeInlineScripts $scripts = null
    ): DocumentDraft {
        $documents = $this->createStub(DocumentDetails::class);
        $documents->method('isNativeBlock')->willReturn($native);

        return new DocumentDraft(
            $this->createStub(OrderDetails::class),
            $documents,
            $this->createStub(AuthorizationInterface::class),
            $this->createStub(ShipmentPackaging::class),
            $this->createStub(BundleFinancialDraft::class),
            $this->createStub(BundleDocumentItems::class),
            $diagnostics,
            $controls,
            new PlainBlockMarkup(),
            $scripts
        );
    }

    /**
     * @param array<string,array<string,string>> $slots Rendered output by slot and block name.
     * @param string[] $containers
     * @param string $form The class of the layout's `form` block.
     */
    private function layout(array $slots, array $containers = [], string $form = Template::class): LayoutInterface
    {
        $html = array_merge(...array_values($slots));
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getChildNames')->willReturnCallback(
            static fn (string $slot): array => array_keys($slots[$slot] ?? [])
        );
        $layout->method('getBlock')->willReturnCallback(
            fn (string $name): mixed => match (true) {
                in_array($name, $containers, true) => false,
                $name === 'form' => $this->createStub($form),
                default => $this->createStub(Template::class),
            }
        );
        $layout->method('renderElement')->willReturnCallback(static fn (string $name): string => $html[$name] ?? '');

        return $layout;
    }
}
