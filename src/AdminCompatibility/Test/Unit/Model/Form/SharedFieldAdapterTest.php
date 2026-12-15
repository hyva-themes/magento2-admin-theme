<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Form;

use Hyva\AdminCompatibility\Model\Category\FormFields as CategoryFields;
use Hyva\AdminCompatibility\Model\Cms\FormFields as CmsFields;
use Hyva\AdminCompatibility\Model\Customer\FormFields as CustomerFields;
use Hyva\AdminCompatibility\Model\Form\FieldExtensions;
use Hyva\AdminCompatibility\Model\Form\FieldTemplate;
use Hyva\AdminCompatibility\Model\Form\PatternValidation;
use Hyva\AdminCompatibility\Model\Form\ProviderRemainder;
use Hyva\AdminCompatibility\Model\Form\TextFieldPresentation;
use Hyva\AdminCompatibility\Model\Form\UiFields;
use Hyva\AdminCompatibility\Model\Product\FormFields as ProductFields;
use Hyva\AdminCompatibility\Model\Ui\StaticTemplate;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Customer\Api\CustomerMetadataInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\View\Element\Template\File\Validator;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\FileSystem;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class SharedFieldAdapterTest extends TestCase
{
    private const TEMPLATE = 'Vendor_Example::reference.phtml';
    private const COMPONENT = 'Vendor_Example/js/reference';
    private const RULE = 'vendor-reference';
    private const NAMES = ['discovered' => 'reference', 'product' => 'product[reference]', 'category' => 'reference',
        'cms' => 'reference', 'customer' => 'customer[reference]'];

    private ObjectManager $objects;
    private FieldExtensions $extensions;
    private ContextInterface $context;
    private UiComponentFactory $factory;

    protected function setUp(): void
    {
        $this->objects = new ObjectManager($this);
        $this->context = $this->createStub(ContextInterface::class);
        $this->factory = $this->createStub(UiComponentFactory::class);
        $files = $this->createStub(FileSystem::class);
        $files->method('getTemplateFileName')->willReturn('/module/reference.phtml');
        $validator = $this->createStub(Validator::class);
        $validator->method('isValid')->willReturn(true);
        $templates = [
            'Magento_Ui::templates/form/element/text.html' => '<span data-bind="text: value, attr: {name: inputName, id: uid}"/>',
            'Vendor_Example::template/summary.html' => '<span class="vendor-summary" text="value()"/>',
            'Vendor_Example::template/detail.html' => '<output data-bind="attr: {id: uid}, text: $data.value()"/>',
            'Vendor_Example::template/format.html' => '<span data-bind="text: format(value)"/>',
            'Vendor_Example::template/click.html' => '<span text="value" click="inspect"/>',
        ];
        $files->method('getStaticFileName')->willReturnCallback(static fn ($id) => isset($templates[$id]) ? $id : false);
        $reader = $this->createStub(File::class);
        $reader->method('fileGetContents')->willReturnCallback(static fn ($id) => $templates[$id]);
        $auth = $this->createStub(AuthorizationInterface::class);
        $auth->method('isAllowed')->willReturnCallback(static fn ($resource) => $resource === 'Vendor_Example::view');
        $this->extensions = new FieldExtensions(
            $files,
            $validator,
            new TextFieldPresentation(new StaticTemplate($files, $reader)),
            $auth,
            [self::COMPONENT => new FieldTemplate(self::TEMPLATE, 'input')],
            [self::RULE => new PatternValidation('[A-Z]+', 'Use uppercase letters.')],
            [
                'Magento_Ui/js/form/element/abstract' => [
                    'input' => ['Vendor_Example/reference' => self::TEMPLATE],
                ],
                'Magento_Ui/js/form/element/select' => [
                    'select' => ['Vendor_Example/reference-select' => self::TEMPLATE],
                ],
            ]
        );
    }

    public function testOneModuleRegistrationPreservesEachHostsFieldNameAndValue(): void
    {
        foreach ($this->prepareForms(['component' => self::COMPONENT, 'validation' => [self::RULE => true]]) as $host => $form) {
            self::assertNotNull($form, $host);
            $field = $this->findField($form, self::NAMES[$host]);
            self::assertSame('ABC', $field['value'], $host);
            self::assertSame(self::TEMPLATE, $field['nativeTemplate'], $host);
            self::assertSame('[A-Z]+', $field['nativePattern'], $host);
        }
    }

    public function testActiveOriginalFieldWrapperContentKeepsTheOriginalForm(): void
    {
        $fields = $this->objects->getObject(UiFields::class, ['extensions' => $this->extensions]);
        $translate = function (array $config) use ($fields): ?array {
            $group = $this->group(['reference' => $config]);
            return $fields->translate(new Fieldset($this->context, ['general' => $group]), ['reference' => 'ABC'], 'example');
        };
        self::assertNotNull($translate([]));
        self::assertNotNull($translate(['additionalInfo' => null, 'addbefore' => '', 'addafter' => false]));
        self::assertNull($translate(['additionalInfo' => '<span>Instructions</span>']));
        self::assertNull($translate(['addbefore' => 'USD']));
        self::assertNull($translate(['addafter' => '0']));
    }

    public function testOnlyStockRequiredTextControlsRejectWhitespaceOnlyInput(): void
    {
        $required = ['validation' => ['required-entry' => true]];
        $group = $this->group([
            'title' => $required,
            'body' => $required + ['formElement' => 'textarea', 'component' => 'Magento_Ui/js/form/element/textarea'],
            'optional' => [],
            'custom' => $required + ['component' => self::COMPONENT],
            'pattern' => ['validation' => ['required-entry' => true, self::RULE => true]],
        ]);
        $form = new Fieldset($this->context, ['general' => $group]);
        $fields = $this->objects->getObject(UiFields::class, ['extensions' => $this->extensions])
            ->translate($form, [], 'example')['groups'][0]['fields'];
        $marked = array_filter($fields, static fn (array $field): bool => !empty($field['rejectBlankText']));
        self::assertSame(['title', 'body'], array_column($marked, 'name'));
    }

    public function testUnmappedControlOrActiveRuleRejectsEachForm(): void
    {
        foreach ([[self::COMPONENT, 'unknown-rule'], ['Unknown_Module/js/control', self::RULE]] as [$component, $rule]) {
            foreach ($this->prepareForms(['component' => $component, 'validation' => [$rule => true]]) as $host => $form) {
                self::assertNull($form, $host);
            }
        }
    }

    public function testAStockComponentCanMapItsElementTemplateAcrossHosts(): void
    {
        $config = ['elementTmpl' => 'Vendor_Example/reference', 'validation' => [self::RULE => true]];
        foreach ($this->prepareForms($config) as $host => $form) {
            self::assertNotNull($form, $host);
            $field = $this->findField($form, self::NAMES[$host]);
            self::assertSame(self::TEMPLATE, $field['nativeTemplate'], $host);
            self::assertSame('ABC', $field['value'], $host);
            self::assertSame('[A-Z]+', $field['nativePattern'], $host);
        }
        foreach ([
            ['component' => 'Other_Module/js/widget'],
            ['listens' => ['value' => 'refresh']],
            ['validation' => ['unknown-active-rule' => true]],
            ['aclResource' => 'Vendor_Example::hidden'],
        ] as $unsupported) {
            foreach ($this->prepareForms($unsupported + $config) as $host => $form) {
                self::assertNull($form, $host);
            }
        }
    }

    public function testCustomSelectRegistrationOnlyAcceptsItsOwnElementTemplate(): void
    {
        $config = ['component' => 'Magento_Ui/js/form/element/select', 'formElement' => 'select',
            'options' => [['value' => 'ABC', 'label' => 'Reference']]];
        foreach ($this->prepareForms($config + ['elementTmpl' => 'Vendor_Example/reference-select']) as $host => $form) {
            self::assertNotNull($form, $host);
            $field = $this->findField($form, self::NAMES[$host]);
            self::assertSame(self::TEMPLATE, $field['nativeTemplate'], $host);
            self::assertSame('ABC', $field['value'], $host);
        }
        foreach ($this->prepareForms($config + ['elementTmpl' => 'Other_Module/widget']) as $host => $form) {
            self::assertNull($form, $host);
        }
    }

    public function testStockAndThirdPartyTextDisplaysUseThePreparedValueAndHostScope(): void
    {
        foreach (['ui/form/element/text' => '', 'Vendor_Example/summary' => 'vendor-summary', 'Vendor_Example/detail' => ''] as $template => $classes) {
            $config = ['elementTmpl' => $template, 'default' => 'default', 'value' => '<prepared>', 'aclResource' => 'Vendor_Example::view'];
            foreach ([[[], '<prepared>'], [['reference' => ''], ''], [['reference' => 0], '0']] as [$record, $value]) {
                foreach ($this->prepareForms($config, $record) as $host => $form) {
                    self::assertNotNull($form, $host);
                    $field = $this->findField($form, self::NAMES[$host]);
                    self::assertSame($value, (string) $field['value'], $host);
                    self::assertTrue($field['displayText'], $host);
                    self::assertSame($classes, $field['displayClass'], $host);
                    self::assertFalse($field['omitUntouched'], $host);
                }
            }
        }
    }

    public function testOrdinaryReadOnlyInputRetainsItsDefaultAndReadonlySemantics(): void
    {
        foreach ($this->prepareForms(['readonly' => true, 'default' => 'Default', 'placeholder' => 'Example'], []) as $host => $form) {
            self::assertNotNull($form, $host);
            $field = $this->findField($form, self::NAMES[$host]);
            self::assertSame('Default', $field['value'], $host);
            self::assertTrue($field['readOnly'], $host);
            self::assertSame('Example', $field['placeholder'], $host);
            self::assertArrayNotHasKey('displayText', $field, $host);
        }
    }

    public function testDisabledTextCanBeSeenButAnInvisibleFieldIsNeverDisplayed(): void
    {
        foreach ($this->prepareForms(['disabled' => true, 'elementTmpl' => 'Vendor_Example/summary']) as $host => $form) {
            self::assertNotNull($form, $host);
            $field = $this->findField($form, self::NAMES[$host]);
            self::assertTrue($field['disabled'], $host);
            self::assertTrue($field['displayText'], $host);
        }
        foreach ($this->prepareForms(['visible' => false, 'elementTmpl' => 'Vendor_Example/summary']) as $host => $form) {
            if ($form !== null) {
                self::assertNull($this->findField($form, self::NAMES[$host]), $host);
            }
        }
    }

    public function testPreparedPhpFieldSubclassNeedsNoRegistration(): void
    {
        $field = new class ($this->context, $this->factory, [], ['name' => 'reference']) extends Field {
            public function getConfiguration(): array
            {
                return ['label' => 'Reference', 'formElement' => 'input', 'elementTmpl' => 'Vendor_Example/summary',
                    'component' => 'Magento_Ui/js/form/element/abstract', 'value' => 'Prepared'];
            }
        };
        $group = $this->group([]);
        $group->addComponent('reference', $field);
        $form = new Fieldset($this->context, ['general' => $group]);
        $fields = $this->objects->getObject(UiFields::class, ['extensions' => $this->extensions]);
        self::assertTrue($fields->supports($form, static function (): void {
            self::fail('Expected a supported field');
        }));
        $translated = $fields->translate($form, [], 'example');
        self::assertSame('Prepared', $this->findField($translated, 'reference')['value']);
        $field->setData('js_config', ['extends' => 'vendor-widget']);
        self::assertFalse($fields->supports($form, static function (): void {
        }));
    }

    public function testUnsupportedDisplayBehavioursOrPermissionUseOriginalForm(): void
    {
        $configs = [
            ['elementTmpl' => 'Vendor_Example/click'], ['elementTmpl' => 'Vendor_Example/format'],
            ['elementTmpl' => 'Vendor_Example/missing'], ['elementTmpl' => 'Vendor_Example/summary', 'validation' => ['required-entry' => true]],
            ['elementTmpl' => 'Vendor_Example/summary', 'component' => 'Vendor_Example/js/picker'],
            ['elementTmpl' => 'Vendor_Example/summary', 'aclResource' => 'Vendor_Example::hidden'],
            ['elementTmpl' => 'Vendor_Example/summary', 'listens' => ['value' => 'update']],
        ];
        foreach ($configs as $config) {
            foreach ($this->prepareForms($config) as $host => $form) {
                self::assertNull($form, $host . ' ' . json_encode($config));
            }
        }
    }

    private function findField(array $form, string $name): ?array
    {
        $groups = isset($form['fields']) ? [$form] : ($form['groups'] ?? $form);
        foreach ($groups as $group) {
            foreach ($group['fields'] ?? [] as $field) {
                if (($field['name'] ?? null) === $name) {
                    return $field;
                }
            }
        }
        return null;
    }

    private function prepareForms(array $custom, array $record = ['reference' => 'ABC']): iterable
    {
        $arguments = ['extensions' => $this->extensions, 'providerRemainder' => new ProviderRemainder()];
        $group = $this->group(['reference' => $custom]);
        $form = new Fieldset($this->context, ['general' => $group]);
        yield 'discovered' => $this->objects->getObject(UiFields::class, $arguments)->translate($form, $record, 'example');
        yield 'category' => $this->objects->getObject(CategoryFields::class, $arguments)
            ->prepare($form, $record, $this->createStub(Category::class));

        $group->setData('config', ['label' => 'General', 'dataScope' => 'data.product']);
        yield 'product' => $this->objects->getObject(ProductFields::class, $arguments)
            ->groups($form, ['product' => $record + ['product_has_weight' => 1]], $this->createStub(Product::class));

        $group = $this->group(['title' => [], 'content' => [], 'store_id' => [], 'reference' => $custom]);
        $cms = new Fieldset($this->context, ['general' => $group]);
        yield 'cms' => $this->objects->getObject(CmsFields::class, $arguments)->prepare($cms, $record, 'block_id', 1);

        $account = $this->group([
            'website_id' => ['options' => [['value' => '1', 'label' => 'Main']]],
            'firstname' => [], 'lastname' => [], 'email' => [], 'group_id' => [], 'reference' => $custom,
        ], true);
        $metadata = $this->createStub(CustomerMetadataInterface::class);
        $metadata->method('getAttributes')->willReturn([]);
        yield 'customer' => $this->objects->getObject(CustomerFields::class, $arguments + ['metadata' => $metadata])
            ->prepare($account, $record + ['entity_id' => 1, 'website_id' => 1, 'store_id' => 1], false);
    }

    private function group(array $configs, bool $alreadyPrepared = false): Fieldset
    {
        $fields = [];
        foreach ($configs as $name => $config) {
            $data = ['name' => $name, 'config' => $config + [
                'formElement' => 'input', 'dataScope' => $name, 'label' => $name,
                'component' => 'Magento_Ui/js/form/element/abstract',
            ]];
            $args = [$this->context, $this->factory, [], $data];
            $fields[$name] = $alreadyPrepared
                ? $this->getMockBuilder(Field::class)->setConstructorArgs($args)->onlyMethods(['prepare'])->getMock()
                : new Field(...$args);
        }
        return new Fieldset($this->context, $fields, [
            'name' => 'general', 'config' => ['label' => 'General'],
            'js_config' => ['component' => 'Magento_Ui/js/form/components/fieldset'],
        ]);
    }
}
