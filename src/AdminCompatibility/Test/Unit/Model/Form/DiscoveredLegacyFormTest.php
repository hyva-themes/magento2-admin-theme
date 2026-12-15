<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Form;

use Hyva\AdminCompatibility\Model\Form\DiscoveredLegacyForm;
use Hyva\AdminCompatibility\Model\Form\LegacyFormButtons;
use Hyva\AdminCompatibility\Model\Form\LegacyFormElements;
use Hyva\AdminCompatibility\Model\Form\LegacyFormExtensions;
use Hyva\AdminCompatibility\Model\Form\ProviderDraft;
use Hyva\AdminCompatibility\Model\Grid\LayoutProbe;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\Grid\PreparedAdminAction;
use Hyva\AdminCompatibility\Model\Ui\LayoutPresentation;
use Hyva\AdminFoundation\Model\Layout\HyvaHandles;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Backend\Block\Widget\Form\Container;
use Magento\Backend\Block\Widget\Tabs;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\SalesRule\Model\Rule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionClass;
use SimpleXMLElement;

class DiscoveredLegacyFormTest extends TestCase
{
    private const CONTENT = '<referenceContainer name="content"><block class="' . Container::class . '" name="rate.edit"/></referenceContainer>';

    private array $recorded = [];
    private ProcessorFactory $updates;
    private Registry $registry;

    public function testFormContainerInLayoutOrDeclaredPageIsRecognised(): void
    {
        $forms = $this->forms(new LegacyFormExtensions(pages: ['vendor_rate_new' => ['content' => Container::class]]));
        self::assertTrue($forms->recognises('vendor_rate_edit', $this->xml(self::CONTENT)));
        self::assertTrue($forms->recognises('vendor_rate_new', $this->xml('')));
        self::assertFalse($forms->recognises('vendor_rate_index', $this->xml(
            '<referenceContainer name="content"><block class="Magento\Backend\Block\Widget\Grid\Container" name="grid"/></referenceContainer>'
        )));
    }

    /** @dataProvider layoutRejections */
    #[DataProvider('layoutRejections')]
    public function testLayoutOutsideTheStockShapeKeepsTheOriginalPage(string $reason, string $body, ?string $pageLayout = null): void
    {
        self::assertNull($this->forms()->prepare('vendor_rate_edit', $this->createStub(ThemeInterface::class), $this->request(), $this->xml($body), $pageLayout));
        self::assertSame([$reason], array_column($this->recorded, 0));
        self::assertSame('vendor_rate_edit', $this->recorded[0][1]['handle']);
    }

    public static function layoutRejections(): array
    {
        $tabs = '<referenceContainer name="left"><block class="' . Tabs::class . '" name="rate.tabs"/></referenceContainer>';
        return [
            'no container' => ['form.legacy.container', '<referenceContainer name="content"/>'],
            'script in head' => ['form.legacy.layout', '<head><script src="Vendor_Rates::js/rate.js"/></head>' . self::CONTENT],
            'container arguments' => ['form.legacy.layout_companions', '<referenceContainer name="content"><block class="' . Container::class
                . '" name="rate.edit"><arguments><argument name="mode" xsi:type="string">x</argument></arguments></block></referenceContainer>'],
            'companion block' => ['form.legacy.layout_companions', self::CONTENT
                . '<referenceContainer name="content"><block class="Magento\Backend\Block\Template" name="rate.note"/></referenceContainer>'],
            'changed block' => ['form.legacy.layout', '<referenceBlock name="rate.edit" template="Vendor_Rates::edit.phtml"/>' . self::CONTENT],
            'tabs with a script' => ['form.legacy.layout_companions', self::CONTENT . str_replace('/>', '><action method="setActiveTab"/></block>', $tabs)],
            'page layout' => ['form.legacy.layout', self::CONTENT, 'admin-empty'],
        ];
    }

    public function testPostAndAjaxRequestsAreNotTranslated(): void
    {
        $request = $this->createStub(Http::class);
        $request->method('isGet')->willReturn(false);
        self::assertNull($this->forms()->prepare('vendor_rate_edit', $this->createStub(ThemeInterface::class), $request, $this->xml(self::CONTENT), null));
        self::assertSame([], $this->recorded);
    }

    public function testTrialRenderLeavesRegisteredRuleFormForMagentoAndRecordsFailure(): void
    {
        /** @var Rule $rule */
        $rule = (new ReflectionClass(Rule::class))->newInstanceWithoutConstructor();
        $forms = $this->forms();
        $this->registry->register('current_rule', $rule);
        $property = (new ReflectionClass(\Magento\Rule\Model\AbstractModel::class))->getProperty('_form');
        $this->updates->method('create')->willReturnCallback(function () use ($rule, $property): never {
            // The trial render fills the rule's own condition form, then fails.
            $property->setValue($rule, $this->createStub(Form::class));
            throw new \RuntimeException('Trial render failed');
        });

        self::assertNull($forms->prepare('vendor_rule_edit', $this->createStub(ThemeInterface::class), $this->request(), $this->xml(self::CONTENT), null));
        self::assertNull($property->getValue($rule));
        self::assertSame(['form.legacy.preparation_failed'], array_column($this->recorded, 0));
    }

    private function forms(?LegacyFormExtensions $extensions = null): DiscoveredLegacyForm
    {
        $diagnostics = $this->createStub(FallbackDiagnostics::class);
        $diagnostics->method('record')->willReturnCallback(function (string $code, array $context = []): void {
            $this->recorded[] = [$code, $context];
        });
        $this->updates = $this->createStub(ProcessorFactory::class);
        $this->registry = new Registry();
        $session = $this->createStub(Session::class);
        $session->method('getData')->willReturn([]);
        return new DiscoveredLegacyForm(
            new LayoutProbe($this->updates, $this->createStub(LegacyLayoutFactory::class)),
            $this->createStub(HyvaHandles::class),
            $this->createStub(LegacyFormElements::class),
            $this->createStub(LegacyFormButtons::class),
            $extensions ?? new LegacyFormExtensions(),
            $this->createStub(PreparedAdminAction::class),
            $this->createStub(AuthorizationInterface::class),
            $diagnostics,
            new ProviderDraft(),
            $session,
            new NullLogger(),
            new LayoutPresentation(),
            $this->registry
        );
    }

    private function request(): Http
    {
        $request = $this->createStub(Http::class);
        $request->method('isGet')->willReturn(true);
        return $request;
    }

    private function xml(string $body): SimpleXMLElement
    {
        return new SimpleXMLElement(
            '<page xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . preg_replace('~^(<head>.*</head>)?~s', '$1<body>', $body, 1) . '</body></page>'
        );
    }
}
