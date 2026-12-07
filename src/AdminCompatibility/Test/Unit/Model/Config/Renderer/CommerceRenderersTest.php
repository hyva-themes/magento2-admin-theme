<?php

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Hyva\AdminCompatibility\Model\Config\Renderer\AnalyticsVertical;
use Hyva\AdminCompatibility\Model\Config\Renderer\FieldRendererInterface;
use Hyva\AdminCompatibility\Model\Config\Renderer\GiftCardPoolGenerate;
use Hyva\AdminCompatibility\Model\Config\Renderer\LoggingActions;
use Hyva\AdminCompatibility\Model\Config\Renderer\PersistentCustomer;
use Hyva\AdminCompatibility\Model\Config\Renderer\ScheduledLogClean;
use Hyva\AdminCompatibility\Model\Config\RendererRegistry;
use Magento\Analytics\Block\Adminhtml\System\Config\Vertical;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Fieldset;
use Magento\Framework\Data\Form\Element\Renderer\RendererInterface;
use Magento\Framework\Data\Form\Element\Text;
use Magento\Framework\DataObject;
use Magento\GiftCardAccount\Block\Adminhtml\System\Config\Generate;
use Magento\Logging\Block\Adminhtml\System\Config\Actions;
use Magento\PersistentHistory\Block\Adminhtml\System\Config\Customer;
use Magento\ScheduledImportExport\Block\Adminhtml\System\Config\Clean;
use PHPUnit\Framework\TestCase;

/**
 * Renderers for frontend models of optional modules; each test is skipped where its module is not installed.
 */
class CommerceRenderersTest extends TestCase
{
    public function testAnalyticsIndustryShowsTheHintAsTitleAndAlwaysSubmitsItsValue(): void
    {
        $this->requireClass(Vertical::class);
        $field = (new AnalyticsVertical($this->registry()))->translate(
            $this->element($this->createStub(Vertical::class), ['id' => 'vertical']),
            $this->createStub(PreparedForm::class),
            ['type' => 'select', 'hint' => 'Industry Data', 'comment' => 'Pick one', 'canInherit' => true, 'inherit' => true]
        );

        self::assertSame('<strong>Industry Data</strong><br>Pick one', $field['comment']);
        self::assertSame('', $field['hint']);
        self::assertFalse($field['canInherit']);
        self::assertFalse($field['inherit']);
    }

    public function testLoggingActionsBecomeCheckboxesAndRejectUnsafeKeys(): void
    {
        $this->requireClass(Actions::class);
        $actions = $this->createStub(Actions::class);
        $actions->method('getLabels')->willReturn(['cms_pages' => 'CMS Pages', 'sales_orders' => 'Orders']);
        $actions->method('getIsChecked')->willReturnCallback(static fn (string $key): bool => $key === 'sales_orders');
        $base = ['type' => 'text', 'validation' => '', 'canInherit' => false];

        $field = (new LoggingActions())->translate($this->element($actions), $this->createStub(PreparedForm::class), $base);

        self::assertSame('checkboxes', $field['controlBlock']);
        self::assertSame([
            ['value' => 'cms_pages', 'label' => 'CMS Pages', 'checked' => false],
            ['value' => 'sales_orders', 'label' => 'Orders', 'checked' => true],
        ], $field['choices']);

        $unsafe = $this->createStub(Actions::class);
        $unsafe->method('getLabels')->willReturn(['a]b' => 'Broken']);
        self::assertNull((new LoggingActions())->translate($this->element($unsafe), $this->createStub(PreparedForm::class), $base));
    }

    public function testPersistentCustomerLocksWhileBothSourcesAreEnabled(): void
    {
        $this->requireClass(Customer::class);
        $field = (new PersistentCustomer($this->registry()))->translate(
            $this->element($this->createStub(Customer::class), ['id' => 'customer']),
            $this->form(['persistent_options_enabled', 'persistent_options_shopping_cart']),
            ['id' => 'persistent_options_customer', 'type' => 'select']
        );

        self::assertSame([
            'kind' => 'lockedValue',
            'value' => '1',
            'when' => [
                ['id' => 'persistent_options_enabled', 'values' => ['1']],
                ['id' => 'persistent_options_shopping_cart', 'values' => ['1']],
            ],
        ], $field['widget']);
    }

    public function testPersistentCustomerFallsBackWithoutItsSources(): void
    {
        $this->requireClass(Customer::class);

        self::assertNull((new PersistentCustomer($this->registry()))->translate(
            $this->element($this->createStub(Customer::class), ['id' => 'customer']),
            $this->form(['persistent_options_enabled']),
            ['id' => 'persistent_options_customer', 'type' => 'select']
        ));
    }

    public function testGiftCardPoolGenerationPostsOnlyWhenAllowed(): void
    {
        $this->requireClass(Generate::class);
        $generate = $this->createStub(Generate::class);
        $generate->method('getUsage')->willReturn(new DataObject(['percent' => 25, 'free' => 75, 'total' => 100]));
        $group = $this->createStub(Fieldset::class);
        $group->method('getHtmlId')->willReturn('giftcard_giftcardaccount_general');
        $element = $this->element($generate);
        $element->setData('container', $group);

        $allowed = (new GiftCardPoolGenerate($this->url(), $this->authorization(true)))
            ->translate($element, $this->createStub(PreparedForm::class), []);
        $denied = (new GiftCardPoolGenerate($this->url(), $this->authorization(false)))
            ->translate($element, $this->createStub(PreparedForm::class), []);

        self::assertSame('postAction', $allowed['widget']['kind']);
        self::assertSame('https://admin/adminhtml/giftcardaccount/generate', $allowed['widget']['url']);
        self::assertSame('giftcard_giftcardaccount_general', $allowed['widget']['changedWithin']);
        self::assertSame('Code Pool used: 25% (free 75 of 100 total).', (string) $allowed['status']);
        self::assertFalse($denied['allowed']);
        self::assertSame([], $denied['widget']);
    }

    public function testScheduledLogCleanLinksToTheOriginalActionOrHidesWithoutAccess(): void
    {
        $this->requireClass(Clean::class);
        $request = $this->createMock(RequestInterface::class);
        $request->expects(self::atLeastOnce())->method('getParam')->with('section')->willReturn('system');
        $form = $this->createStub(PreparedForm::class);
        $form->method('getRequest')->willReturn($request);
        $url = $this->createMock(UrlInterface::class);
        $url->expects(self::once())->method('getUrl')->with('adminhtml/scheduled_operation/logClean', ['section' => 'system'])->willReturn('https://clean');
        $element = $this->element($this->createStub(Clean::class));

        $field = (new ScheduledLogClean($url, $this->authorization(true)))->translate($element, $form, []);

        self::assertSame('actionLink', $field['controlBlock']);
        self::assertSame('https://clean', $field['url']);
        self::assertFalse((new ScheduledLogClean($url, $this->authorization(false)))->translate($element, $form, [])['visible']);
    }

    private function requireClass(string $class): void
    {
        if (!class_exists($class)) {
            self::markTestSkipped($class . ' is not installed.');
        }
    }

    private function element(RendererInterface $renderer, array $configuration = []): AbstractElement
    {
        $element = (new \ReflectionClass(Text::class))->newInstanceWithoutConstructor();
        $element->setRenderer($renderer);
        $element->setData('field_config', $configuration);

        return $element;
    }

    private function registry(): RendererRegistry
    {
        $standard = $this->createStub(FieldRendererInterface::class);
        $standard->method('translate')->willReturnCallback(static fn ($element, $form, array $field): array => $field);
        $registry = $this->createStub(RendererRegistry::class);
        $registry->method('resolve')->willReturnCallback(
            static fn (array $configuration) => isset($configuration['frontend_model']) ? null : $standard
        );

        return $registry;
    }

    private function form(array $elements): PreparedForm
    {
        $data = $this->createStub(Form::class);
        $data->method('getElement')->willReturnCallback(
            fn (string $id) => in_array($id, $elements, true) ? $this->createStub(AbstractElement::class) : null
        );
        $form = $this->createStub(PreparedForm::class);
        $form->method('getForm')->willReturn($data);

        return $form;
    }

    private function url(): UrlInterface
    {
        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(static fn (string $route): string => 'https://admin/' . $route);

        return $url;
    }

    private function authorization(bool $allowed): AuthorizationInterface
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn($allowed);

        return $authorization;
    }
}
