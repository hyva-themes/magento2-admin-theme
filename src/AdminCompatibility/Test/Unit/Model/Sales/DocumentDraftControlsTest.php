<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

use Hyva\AdminCompatibility\Model\Sales\DocumentDraft;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Backend\Block\Template as BackendTemplate;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class DocumentDraftControlsTest extends TestCase
{
    private const NATIVE = [
        'block' => Template::class, 'visible' => 'getNameInLayout', 'native' => true,
        'template' => 'Hyva_AdminCompatibility::order/create/refund-store-credit.phtml',
    ];

    public function testAVisibleControlWithoutANativeTemplateKeepsTheOriginalPage(): void
    {
        $definition = ['native' => false] + self::NATIVE;

        self::assertFalse($this->call('supportsControls', ['customerbalance.creditmemo' => $definition], $this->layout('visible')));
        self::assertTrue($this->call('supportsControls', ['customerbalance.creditmemo' => $definition], $this->layout('')));
    }

    public function testANativeControlStaysNative(): void
    {
        self::assertTrue($this->call('supportsControls', ['customerbalance.creditmemo' => self::NATIVE], $this->layout('visible')));
    }

    public function testAControlOfAnotherClassKeepsTheOriginalPage(): void
    {
        $definition = ['block' => 'Vendor\Module\Block\Other'] + self::NATIVE;

        self::assertFalse($this->call('supportsControls', ['customerbalance.creditmemo' => $definition], $this->layout('visible')));
    }

    public function testRendersTheTemplateOfVisibleNativeControls(): void
    {
        $controls = ['customerbalance.creditmemo' => self::NATIVE];

        self::assertSame(
            ['customerbalance.creditmemo' => '<input name="creditmemo[refund_customerbalance_return]">'],
            $this->call('controls', $controls, $this->layout('visible'), ['flags' => []])
        );
        self::assertSame([], $this->call('controls', $controls, $this->layout('')));
    }

    private function call(string $method, array $controls, LayoutInterface $layout, ?array $restored = null): mixed
    {
        $draft = (new \ReflectionClass(DocumentDraft::class))->newInstanceWithoutConstructor();
        $diagnostics = $this->createStub(FallbackDiagnostics::class);
        (function () use ($controls, $diagnostics): void {
            $this->optionalControls = $controls;
            $this->diagnostics = $diagnostics;
        })->call($draft);
        $arguments = $method === 'controls' ? [$layout, $restored] : [$layout];

        return (new \ReflectionMethod(DocumentDraft::class, $method))->invoke($draft, ...$arguments);
    }

    private function layout(string $visible): LayoutInterface
    {
        $control = $this->createMock(Template::class);
        $control->method('getNameInLayout')->willReturn($visible);
        $rendered = $this->createMock(BackendTemplate::class);
        $rendered->method('setTemplate')->willReturnSelf();
        $rendered->method('setData')->willReturnSelf();
        $rendered->method('toHtml')->willReturn('<input name="creditmemo[refund_customerbalance_return]">');
        $layout = $this->createMock(LayoutInterface::class);
        $layout->method('getBlock')->willReturnMap([['customerbalance.creditmemo', $control]]);
        $layout->method('getChildNames')->willReturnMap([
            ['submit_before', []], ['submit_after', []], ['order_payment_additional', []],
            ['extra_customer_info', ['customerbalance.creditmemo']],
        ]);
        $layout->method('createBlock')->willReturn($rendered);

        return $layout;
    }
}
