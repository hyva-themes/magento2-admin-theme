<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Form;

use Hyva\AdminCompatibility\Model\Form\Compatibility;
use Hyva\AdminCompatibility\Model\Form\FieldBehavior;
use Hyva\AdminCompatibility\Model\Form\FieldExtensions;
use Hyva\AdminCompatibility\Model\Form\FormSectionInterface;
use Hyva\AdminCompatibility\Model\Form\ProviderDraft;
use Hyva\AdminCompatibility\Model\Form\TextFieldPresentation;
use Hyva\AdminCompatibility\Model\Form\UiFields;
use Hyva\AdminCompatibility\Model\Form\UiForm;
use Hyva\AdminCompatibility\Model\Form\UiFormButtons;
use Hyva\AdminCompatibility\Model\Form\UiSwitchers;
use Hyva\AdminCompatibility\Model\Grid\PreparedAdminAction;
use Hyva\AdminCompatibility\Model\Ui\JsOverrides;
use Hyva\AdminCompatibility\Model\Ui\StaticTemplate;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Laminas\Stdlib\Parameters;
use Magento\Framework\Api\Filter;
use Magento\Framework\Api\FilterBuilder;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\View\Element\Template\File\Validator;
use Magento\Framework\View\Element\UiComponent\ContextFactory;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponent\DataProvider\DataProviderInterface;
use Magento\Framework\View\Element\UiComponent\Processor;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\FileSystem;
use Magento\Framework\View\Layout\Data\StructureFactory;
use Magento\Framework\View\LayoutFactory;
use Magento\Ui\Component\DataSource;
use Magento\Ui\Component\Form;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A form-level data scope below "data" ("data.general"): Magento's layout joins it before every fieldset's and field's
 * scope (core/renderer/layout.js), each field reads record.general.<field> and inputName drops the leading "data"
 * (form/element/abstract.js), so the provider data posts as general[<field>] (form/provider.js save()).
 */
#[AllowMockObjectsWithoutExpectations]
class FormDataScopeTest extends TestCase
{
    private const NAMESPACE = 'vendor_item_form';
    private const SOURCE = 'vendor_item_form_data_source';

    /** @var string[] fallback reasons recorded by the last prepare() */
    private array $reasons = [];

    /** @var Compatibility|null the module declarations, when a test registers any */
    private ?Compatibility $compatibility = null;

    public function testFieldsReadAndPostBelowTheFormScope(): void
    {
        $record = ['general' => ['id' => '5', 'title' => 'Hello', 'notes' => 'Kept'], 'store_id' => '1'];
        $prepared = $this->prepare('data.general', $record, '5');

        self::assertSame([], $this->reasons);
        self::assertSame(['general[title]', 'general[code]'], $this->names($prepared));
        self::assertSame(['Hello', 'default-code'], array_column($prepared['groups'][0]['fields'], 'value'));
        self::assertSame('vendor-item-form-general-title', $prepared['groups'][0]['fields'][0]['id']);
        // Values no field shows post back where the record holds them, as Magento's provider posts its whole data.
        $hidden = array_column($prepared['hidden'], 'value', 'name');
        self::assertSame(['general[id]' => '5', 'general[notes]' => 'Kept', 'store_id' => '1'], $hidden);
    }

    public function testAFieldsetScopeAndAFieldScopeComposeBelowTheFormScope(): void
    {
        $prepared = $this->prepare('data.general', ['general' => ['id' => '5', 'meta' => ['title' => 'T']]], '5', [
            'dataScope' => 'meta',
        ]);

        self::assertSame(['general[meta][title]', 'general[meta][code]'], $this->names($prepared));
        self::assertSame('T', $prepared['groups'][0]['fields'][0]['value']);
    }

    public function testATwoKeyFormScopeNestsBothKeys(): void
    {
        $prepared = $this->prepare('data.item.general', ['item' => ['general' => ['id' => '5', 'title' => 'X']]], '5');

        self::assertSame(['item[general][title]', 'item[general][code]'], $this->names($prepared));
    }

    public function testPlainDataScopeIsUnchanged(): void
    {
        $prepared = $this->prepare('data', ['id' => '5', 'title' => 'Hello'], '5');

        self::assertSame(['title', 'code'], $this->names($prepared));
        self::assertSame(['id' => '5'], array_column($prepared['hidden'], 'value', 'name'));
    }

    public function testScopesTheNativeFormCannotReproduceKeepTheOriginalForm(): void
    {
        foreach (['general', 'data.', 'data.general.a.b', 'data.1st', 'data.gen-eral'] as $scope) {
            $this->reasons = [];
            self::assertNull($this->prepare($scope, [], null), $scope);
            self::assertSame(['form-component-unsupported'], $this->reasons, $scope);
        }

        // Form, fieldset and field together exceed the three keys the field translator posts as nested names.
        $this->reasons = [];
        self::assertNull($this->prepare('data.item.general', [], null, ['dataScope' => 'meta']));
        self::assertSame(['form-controls-unsupported'], $this->reasons);
    }

    public function testRecordOfAnotherIdIsRejected(): void
    {
        self::assertNull($this->prepare('data.general', ['general' => ['id' => '6']], '5'));
        self::assertSame(['form-record-unsupported'], $this->reasons);
    }

    public function testARegisteredSectionKeepsTheOriginalForm(): void
    {
        // A section reads and posts top-level record keys; it is never asked below a form-level scope.
        $section = $this->createMock(FormSectionInterface::class);
        $section->expects(self::never())->method('translate');
        $this->compatibility = new Compatibility([self::NAMESPACE . '.general' => $section]);

        self::assertNull($this->prepare('data.general', ['general' => ['id' => '5']], '5'));
        self::assertSame(['form-section-unsupported'], $this->reasons);
    }

    public function testSwitcherRulesKeepTheOriginalForm(): void
    {
        // UiSwitchers names targets by their own data scope, which does not include the form's.
        $switcher = [
            'formElement' => 'select', 'component' => 'Magento_Ui/js/form/element/select', 'default' => '0',
            'options' => [['value' => '0', 'label' => 'No'], ['value' => '1', 'label' => 'Yes']],
            'switcherConfig' => ['enabled' => true, 'rules' => [['value' => '1', 'actions' => [[
                'target' => 'vendor_item_form.vendor_item_form.general.title', 'callback' => 'show',
            ]]]]],
        ];
        self::assertNotNull($this->prepare('data', ['id' => '5'], '5', [], $switcher));
        self::assertNull($this->prepare('data.general', ['general' => ['id' => '5']], '5', [], $switcher));
        self::assertSame(['form-switcher-unsupported'], $this->reasons);
    }

    private function prepare(
        string $scope,
        array $record,
        ?string $id,
        array $fieldsetConfig = [],
        array $codeConfig = []
    ): ?array {
        $this->reasons = [];
        $context = $this->createStub(ContextInterface::class);
        $context->method('getNamespace')->willReturn(self::NAMESPACE);
        $context->method('getProcessor')->willReturn($this->createStub(Processor::class));
        $context->method('getRequestParam')->willReturn($id);
        $provider = $this->createStub(DataProviderInterface::class);
        $provider->method('getName')->willReturn(self::SOURCE);
        $provider->method('getPrimaryFieldName')->willReturn('id');
        $provider->method('getRequestFieldName')->willReturn('id');
        $provider->method('getConfigData')->willReturn(['submit_url' => 'https://shop.test/admin/vendor/item/save/']);
        $provider->method('getData')->willReturn($id === null ? [] : [$id => $record]);
        $context->method('getDataProvider')->willReturn($provider);

        $filters = $this->createStub(FilterBuilder::class);
        $filters->method('setField')->willReturnSelf();
        $filters->method('setValue')->willReturnSelf();
        $filters->method('create')->willReturn($this->createStub(Filter::class));
        $factory = $this->createStub(UiComponentFactory::class);
        $field = fn (string $name, array $config): Field => $this->getMockBuilder(Field::class)
            ->setConstructorArgs([$context, $factory, [], ['name' => $name, 'config' => $config + [
                'formElement' => 'input', 'dataScope' => $name, 'label' => $name, 'dataType' => 'text',
                'component' => 'Magento_Ui/js/form/element/abstract', 'template' => 'ui/form/field',
            ]]])
            ->onlyMethods(['prepare'])
            ->getMock();
        $general = new Fieldset($context, [
            'title' => $field('title', ['sortOrder' => 10]),
            'code' => $field('code', $codeConfig + ['sortOrder' => 20, 'default' => 'default-code']),
        ], [
            'name' => 'general',
            'config' => $fieldsetConfig + ['label' => 'General', 'sortOrder' => 10],
            'js_config' => ['component' => 'Magento_Ui/js/form/components/fieldset'],
        ]);
        $source = new DataSource($context, $provider, [], [
            'name' => self::SOURCE,
            'js_config' => ['component' => 'Magento_Ui/js/form/provider'],
        ]);
        $providerPath = self::NAMESPACE . '.' . self::SOURCE;
        $form = new Form($context, $filters, [self::SOURCE => $source, 'general' => $general], [
            'name' => self::NAMESPACE,
            'template' => 'templates/form/default',
            'config' => ['namespace' => self::NAMESPACE, 'dataScope' => $scope],
            'js_config' => [
                'component' => 'Magento_Ui/js/form/form', 'provider' => $providerPath, 'deps' => $providerPath,
            ],
        ]);

        return $this->form($context, $form)->prepare(self::NAMESPACE, 'Vendor_Items::items', $this->request($id));
    }

    private function names(array $prepared): array
    {
        return array_column($prepared['groups'][0]['fields'], 'name');
    }

    private function form(ContextInterface $context, Form $form): UiForm
    {
        $compatibility = $this->compatibility ?? new Compatibility();
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(true);
        $actions = $this->createStub(PreparedAdminAction::class);
        $actions->method('getResource')->willReturn('Vendor_Items::save');
        $contexts = $this->createStub(ContextFactory::class);
        $contexts->method('create')->willReturn($context);
        $components = $this->createStub(UiComponentFactory::class);
        $components->method('create')->willReturn($form);
        $buttons = $this->createStub(UiFormButtons::class);
        $buttons->method('translate')->willReturn([]);
        $diagnostics = $this->createStub(FallbackDiagnostics::class);
        $diagnostics->method('record')->willReturnCallback(function (string $code): void {
            $this->reasons[] = $code;
        });
        $files = $this->createStub(FileSystem::class);
        $files->method('getStaticFileName')->willReturn(false);
        $extensions = new FieldExtensions(
            $files,
            $this->createStub(Validator::class),
            new TextFieldPresentation(new StaticTemplate($files, $this->createStub(File::class))),
            $authorization
        );
        $fields = (new ObjectManager($this))->getObject(UiFields::class, [
            'extensions' => $extensions,
            'behavior' => new FieldBehavior(),
            'compatibility' => $compatibility,
        ]);

        return new UiForm(
            $authorization,
            $actions,
            $this->createStub(LayoutFactory::class),
            $contexts,
            $this->createStub(StructureFactory::class),
            $components,
            $fields,
            new UiSwitchers(),
            $buttons,
            new ProviderDraft(),
            $diagnostics,
            $this->createStub(LoggerInterface::class),
            $compatibility,
            $this->createStub(JsOverrides::class)
        );
    }

    private function request(?string $id): Http
    {
        $request = $this->createStub(Http::class);
        $request->method('isGet')->willReturn(true);
        $request->method('isAjax')->willReturn(false);
        $request->method('getParam')->willReturn($id);
        $request->method('getUserParams')->willReturn($id === null ? [] : ['id' => $id]);
        $request->method('getQuery')->willReturn(new Parameters([]));
        return $request;
    }
}
