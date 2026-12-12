<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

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

    public function testKeepsTheOriginalPageForABlockThatNeedsMagentosScriptRuntime(): void
    {
        $diagnostics = $this->createMock(FallbackDiagnostics::class);
        $diagnostics->expects(self::once())->method('record')->with(
            'document-submit-block-unsupported',
            ['block' => 'mollie.payment.hold.warning', 'needs' => 'script']
        );
        $layout = $this->layout(['submit_before' => [
            'vendor.notice' => '<p>Note</p>',
            'mollie.payment.hold.warning' => '<div class="warning">Partial</div><script>(() => {})();</script>',
        ]]);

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

    private function draft(FallbackDiagnostics $diagnostics, array $controls = [], bool $native = false): DocumentDraft
    {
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
            new PlainBlockMarkup()
        );
    }

    /**
     * @param array<string,array<string,string>> $slots Rendered output by slot and block name.
     * @param string[] $containers
     */
    private function layout(array $slots, array $containers = []): LayoutInterface
    {
        $html = array_merge(...array_values($slots));
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getChildNames')->willReturnCallback(
            static fn (string $slot): array => array_keys($slots[$slot] ?? [])
        );
        $layout->method('getBlock')->willReturnCallback(
            fn (string $name): mixed => in_array($name, $containers, true) ? false : $this->createStub(Template::class)
        );
        $layout->method('renderElement')->willReturnCallback(static fn (string $name): string => $html[$name] ?? '');

        return $layout;
    }
}
