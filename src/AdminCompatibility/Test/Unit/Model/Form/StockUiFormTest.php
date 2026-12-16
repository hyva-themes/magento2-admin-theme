<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Form;

use Hyva\AdminCompatibility\Model\Form\FieldBehavior;
use Hyva\AdminCompatibility\Model\Form\FieldExtensions;
use Hyva\AdminCompatibility\Model\Form\TextFieldPresentation;
use Hyva\AdminCompatibility\Model\Form\UiFields;
use Hyva\AdminCompatibility\Model\Ui\StaticTemplate;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\View\Element\Template\File\Validator;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Framework\View\FileSystem;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

/**
 * A form built only from stock Magento_Ui components renders natively without registration (modelled on an RMA module's
 * rma_item_condition_form and its store view labels modifier); a custom element still keeps the original form.
 */
#[AllowMockObjectsWithoutExpectations]
class StockUiFormTest extends TestCase
{
    private ContextInterface $context;
    private UiComponentFactory $factory;
    private UiFields $fields;

    protected function setUp(): void
    {
        $this->context = $this->createStub(ContextInterface::class);
        $this->factory = $this->createStub(UiComponentFactory::class);
        $files = $this->createStub(FileSystem::class);
        $files->method('getStaticFileName')->willReturn(false);
        $auth = $this->createStub(AuthorizationInterface::class);
        $auth->method('isAllowed')->willReturn(true);
        $extensions = new FieldExtensions(
            $files,
            $this->createStub(Validator::class),
            new TextFieldPresentation(new StaticTemplate($files, $this->createStub(File::class))),
            $auth
        );
        $this->fields = (new ObjectManager($this))->getObject(UiFields::class, [
            'extensions' => $extensions,
            'behavior' => new FieldBehavior(),
        ]);
    }

    public function testStockOnlyFormWithNestedStoreLabelsIsNative(): void
    {
        $form = $this->form();
        self::assertTrue($this->fields->supports($form, static function (UiComponentInterface $control, string $reason = ''): void {
            self::fail('Unexpected rejection of ' . $control->getName() . ': ' . $reason);
        }));

        $record = ['entity_id' => '1', 'code' => 'damaged', 'label' => 'Damaged', 'is_active' => '1', 'sort_order' => '10',
            'store_labels' => ['1' => 'Beschädigt']];
        $translated = $this->fields->translate($form, $record, 'rma-item-condition-form');
        self::assertNotNull($translated);
        [$general, $labels] = $translated['groups'];
        self::assertSame(['code', 'label', 'is_active', 'sort_order'], array_column($general['fields'], 'name'));
        self::assertSame(['required-entry' => true, 'no-marginal-whitespace' => true], $general['fields'][0]['validation']);
        self::assertSame(['validate-digits' => true], $general['fields'][3]['validation']);
        self::assertSame(['1', '0'], [$general['fields'][2]['valueMap']['true'], $general['fields'][2]['valueMap']['false']]);
        self::assertSame(['entity_id'], array_column($translated['hidden'], 'name'));

        self::assertSame('Store View Specific Labels', $labels['label']);
        self::assertSame(['store_labels[1]', 'store_labels[2]'], array_column($labels['fields'], 'name'));
        self::assertSame(['Beschädigt', ''], array_column($labels['fields'], 'value'));
        self::assertSame('rma-item-condition-form-store_labels-1', $labels['fields'][0]['id']);
    }

    public function testSwitchedOffStockRuleIsNotPassedToTheTemplate(): void
    {
        $form = $this->form(['sort_order' => ['validation' => ['validate-digits' => false]]]);
        $translated = $this->fields->translate($form, ['sort_order' => '10'], 'example');
        self::assertSame([], $translated['groups'][0]['fields'][3]['validation']);
    }

    public function testCustomElementOrRuleKeepsTheOriginalFormAndNamesTheNode(): void
    {
        $cases = [
            [['component' => 'Vendor_Module/js/form/element/code'], 'form-field-renderer-unsupported', []],
            [['validation' => ['vendor-code-rule' => true]], 'form-field-validator-unsupported', ['rule' => 'vendor-code-rule']],
            // A stock rule the native text input does not enforce is not taken on trust either.
            [['validation' => ['validate-alphanum' => true]], 'form-field-validator-unsupported', ['rule' => 'validate-alphanum']],
            [['elementTmpl' => 'Vendor_Module/form/element/code'], 'form-field-renderer-unsupported', []],
        ];
        foreach ($cases as [$custom, $expected, $detail]) {
            $rejected = [];
            $supported = $this->fields->supports(
                $this->form(['code' => $custom]),
                static function (UiComponentInterface $control, string $reason = '', array $context = []) use (&$rejected): void {
                    $rejected = [$control->getName(), $reason, $context];
                }
            );
            self::assertFalse($supported, json_encode($custom));
            self::assertSame(['code', $expected, $detail], $rejected, json_encode($custom));
        }
    }

    public function testStockUploaderFieldKeepsTheOriginalFormAndNamesTheField(): void
    {
        // Page Builder's uploader mixin is declared compatible; the uploader itself has no native renderer.
        $uploaders = [
            ['formElement' => 'fileUploader', 'component' => 'Magento_Ui/js/form/element/file-uploader',
                'template' => 'ui/form/element/uploader/uploader', 'dataType' => 'file'],
            ['formElement' => 'imageUploader', 'component' => 'Magento_Ui/js/form/element/image-uploader',
                'template' => 'ui/form/element/uploader/image', 'dataType' => 'string'],
        ];
        foreach ($uploaders as $uploader) {
            $rejected = [];
            $supported = $this->fields->supports(
                $this->form(['code' => $uploader + ['uploaderConfig' => ['url' => '/admin/vendor/item/upload']]]),
                static function (UiComponentInterface $control, string $reason = '') use (&$rejected): void {
                    $rejected = [$control->getName(), $reason];
                }
            );
            self::assertFalse($supported, $uploader['formElement']);
            self::assertSame(['code', 'form-field-renderer-unsupported'], $rejected, $uploader['formElement']);
        }
    }

    public function testStockRulesOnlyApplyToThePlainTextInput(): void
    {
        $rejected = null;
        $form = $this->form(['code' => [
            'formElement' => 'textarea', 'component' => 'Magento_Ui/js/form/element/textarea',
        ]]);
        self::assertFalse($this->fields->supports($form, static function (UiComponentInterface $control, string $reason = '') use (&$rejected): void {
            $rejected = $reason;
        }));
        self::assertSame('form-field-validator-unsupported', $rejected);
    }

    public function testNestedFieldsetWithItsOwnDataScopeOrBehaviourIsRejectedByName(): void
    {
        foreach ([['dataScope' => 'store_labels'], ['imports' => ['visible' => '${ $.provider }:data.multi']]] as $config) {
            $rejected = null;
            $form = $this->form([], $config);
            self::assertFalse($this->fields->supports($form, static function (UiComponentInterface $control) use (&$rejected): void {
                $rejected = $control->getName();
            }), json_encode($config));
            self::assertSame('website_1', $rejected, json_encode($config));
        }
    }

    public function testNestedScopeCannotCollideWithAPlainField(): void
    {
        $form = $this->form(['label' => ['dataScope' => 'store_labels']]);
        self::assertNull($this->fields->translate($form, [], 'example'));
    }

    public function testTopLevelFieldsetDataScopeNestsItsFieldsLikeMagentosSerializer(): void
    {
        // Modelled on Adobe Commerce's event_provider_form: the provider returns a plain item list, which Magento's
        // form wraps as ['general' => item], and the fieldset's data scope "general" maps the fields into it.
        $general = $this->fieldset('general', 'Event Provider configuration', 10, [
            'provider_id' => ['validation' => ['required-entry' => true]],
            'label' => [],
        ], [], ['dataScope' => 'general', 'collapsible' => false, 'opened' => true]);
        $form = new Fieldset($this->context, ['general' => $general]);
        self::assertTrue($this->fields->supports($form, static function (UiComponentInterface $control, string $reason = ''): void {
            self::fail('Unexpected rejection of ' . $control->getName() . ': ' . $reason);
        }));

        $translated = $this->fields->translate($form, ['general' => ['id' => '4', 'provider_id' => 'QA', 'label' => 'Label']], 'event');

        self::assertSame(['general[provider_id]', 'general[label]'], array_column($translated['groups'][0]['fields'], 'name'));
        self::assertSame(['QA', 'Label'], array_column($translated['groups'][0]['fields'], 'value'));

        $invalid = $this->fieldset('general', 'General', 10, ['label' => []], [], ['dataScope' => 'general.nested']);
        self::assertFalse($this->fields->supports(new Fieldset($this->context, ['general' => $invalid]), static fn () => null));
        // A plain field elsewhere cannot use the scope's name.
        $other = $this->fieldset('other', 'Other', 20, ['general' => []]);
        self::assertNull($this->fields->translate(new Fieldset($this->context, ['general' => $general, 'other' => $other]), [], 'event'));
    }

    public function testTabsLayoutScopesEachTopLevelFieldsetByItsName(): void
    {
        // Modelled on Adobe Commerce's support_report_new_form: Magento's "tabs" layout gives each top-level
        // fieldset the data scope data.<fieldset>, so its fields post as general[...].
        $general = $this->fieldset('general', 'General', 10, ['report_title' => []]);
        $tabs = ['layout' => ['type' => 'tabs', 'navContainerName' => 'left']];
        $translated = $this->fields->translate(new Fieldset($this->context, ['general' => $general], $tabs), [], 'report');

        self::assertSame(['general[report_title]'], array_column($translated['groups'][0]['fields'], 'name'));

        // A fieldset that declares its own scope would need Magento's tab scoping rules; it keeps the original form.
        $scoped = $this->fieldset('general', 'General', 10, ['report_title' => []], [], ['dataScope' => 'general']);
        self::assertNull($this->fields->translate(new Fieldset($this->context, ['general' => $scoped], $tabs), [], 'report'));
        // So would a form-level data scope above the tabs.
        $form = new Fieldset($this->context, ['general' => $general], $tabs);
        self::assertNull($this->fields->translate($form, [], 'report', [], [], false, null, 'report'));
    }

    public function testSelectWithoutACaptionStartsOnItsFirstOptionLikeMagento(): void
    {
        // Modelled on Adobe Commerce's invitation_form: Magento's select element picks the first option when the
        // record has no value and the options have no empty caption, and the form posts that option.
        $options = [['value' => '1', 'label' => 'General'], ['value' => '2', 'label' => 'Wholesale']];
        $select = ['formElement' => 'select', 'component' => 'Magento_Ui/js/form/element/select', 'options' => $options];
        $form = new Fieldset($this->context, ['general' => $this->fieldset('general', 'General', 10, ['group_id' => $select])]);

        self::assertSame('1', $this->fields->translate($form, [], 'invitation')['groups'][0]['fields'][0]['value']);
        self::assertSame('2', $this->fields->translate($form, ['group_id' => '2'], 'invitation')['groups'][0]['fields'][0]['value']);

        $captioned = $this->fieldset('general', 'General', 10, ['group_id' => ['options' => [
            ['value' => '', 'label' => 'Please select'], ...$options,
        ]] + $select]);
        $translated = $this->fields->translate(new Fieldset($this->context, ['general' => $captioned]), [], 'invitation');
        self::assertSame('', $translated['groups'][0]['fields'][0]['value']);
    }

    private function form(array $overrides = [], array $websiteConfig = []): Fieldset
    {
        $required = ['required-entry' => true];
        $general = $this->fieldset('general', 'General', 10, [
            'entity_id' => ['visible' => false],
            'code' => ['validation' => $required + ['no-marginal-whitespace' => true], 'sortOrder' => 10,
                'notice' => 'Unique identifier. Cannot be changed after creation.'],
            'label' => ['validation' => $required, 'sortOrder' => 20],
            'is_active' => ['formElement' => 'checkbox', 'component' => 'Magento_Ui/js/form/element/single-checkbox',
                'dataType' => 'boolean', 'default' => 1, 'prefer' => 'toggle', 'valueMap' => ['false' => 0, 'true' => 1],
                'sortOrder' => 30],
            'sort_order' => ['validation' => ['validate-digits' => true], 'sortOrder' => 40],
        ], $overrides);
        $website = $this->fieldset('website_1', 'Main Website', 0, [
            'store_label_1' => ['dataScope' => 'store_labels.1', 'label' => 'Default Store View', 'sortOrder' => 0],
            'store_label_2' => ['dataScope' => 'store_labels.2', 'label' => 'German', 'sortOrder' => 1],
        ], [], $websiteConfig + ['collapsible' => true, 'opened' => true]);
        $labels = new Fieldset($this->context, ['website_1' => $website], [
            'name' => 'store_labels',
            'config' => ['label' => 'Store View Specific Labels', 'collapsible' => true, 'opened' => false, 'sortOrder' => 20],
            'js_config' => ['component' => 'Magento_Ui/js/form/components/fieldset'],
        ]);
        return new Fieldset($this->context, ['general' => $general, 'store_labels' => $labels]);
    }

    private function fieldset(
        string $name,
        string $label,
        int $sortOrder,
        array $configs,
        array $overrides = [],
        array $config = []
    ): Fieldset {
        $fields = [];
        foreach ($configs as $field => $settings) {
            $fields[$field] = new Field($this->context, $this->factory, [], ['name' => $field, 'config' => ($overrides[$field] ?? [])
                + $settings + [
                    'formElement' => 'input', 'dataScope' => $field, 'label' => $field, 'dataType' => 'text',
                    'component' => 'Magento_Ui/js/form/element/abstract', 'template' => 'ui/form/field',
                ]]);
        }
        return new Fieldset($this->context, $fields, [
            'name' => $name,
            'config' => $config + ['label' => $label, 'sortOrder' => $sortOrder],
            'js_config' => ['component' => 'Magento_Ui/js/form/components/fieldset'],
        ]);
    }
}
