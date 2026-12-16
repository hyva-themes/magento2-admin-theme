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
use Hyva\AdminCompatibility\Model\Form\UiFormSubmission;
use Hyva\AdminCompatibility\Model\Ui\StaticTemplate;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Phrase;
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
 * Magento_Ui's stock checkbox set (formElement checkboxset, Magento_Ui/js/form/element/checkbox-set) as checkboxes, or
 * radios without `multiple`, with the value Magento's element starts from and posts.
 */
#[AllowMockObjectsWithoutExpectations]
class UiCheckboxSetTest extends TestCase
{
    private const OPTIONS = [
        ['value' => 'email', 'label' => 'Email'],
        ['value' => 'sms', 'label' => 'Text message'],
        ['value' => 3, 'label' => 'Post'],
    ];

    /** @var ContextInterface */
    private ContextInterface $context;

    /** @var UiFields */
    private UiFields $fields;

    protected function setUp(): void
    {
        $this->context = $this->createStub(ContextInterface::class);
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

    public function testMultipleSetIsAGroupOfCheckboxesWithTheStoredList(): void
    {
        $form = $this->form(['validation' => ['required-entry' => true], 'notice' => 'How we reach the customer.']);
        $this->assertSupported($form);

        $field = $this->field($form, ['channels' => ['sms', 'email']]);

        self::assertSame('checkboxes', $field['type']);
        self::assertSame('channels', $field['name']);
        // The stored order is kept: Magento posts the list in that order.
        self::assertSame(['sms', 'email'], $field['value']);
        self::assertSame([
            ['value' => 'email', 'label' => 'Email'],
            ['value' => 'sms', 'label' => 'Text message'],
            ['value' => '3', 'label' => 'Post'],
        ], $field['options']);
        self::assertTrue($field['required']);
        self::assertSame('How we reach the customer.', $field['notice']);
    }

    public function testSetWithoutMultipleIsARadioGroupWithOneValue(): void
    {
        $form = $this->form(['multiple' => false]);

        $field = $this->field($form, ['channels' => 'sms']);
        self::assertSame('radios', $field['type']);
        self::assertSame('sms', $field['value']);

        // No radio chosen: Magento's element holds and posts an empty value.
        self::assertSame('', $this->field($form, [])['value']);
        self::assertSame('3', $this->field($this->form(['multiple' => false, 'default' => '3']), [])['value']);
    }

    public function testMultipleSetStartsFromItsDefaultListOrNoneLikeMagento(): void
    {
        self::assertSame([], $this->field($this->form(), [])['value']);
        self::assertSame([], $this->field($this->form(), ['channels' => ''])['value']);
        // A default that is not a list is ignored by the element.
        self::assertSame([], $this->field($this->form(['default' => 'email']), [])['value']);
        self::assertSame(['email'], $this->field($this->form(['default' => ['email']]), [])['value']);
        self::assertSame(['email'], $this->field($this->form(['default' => ['email']]), ['channels' => ''])['value']);
        // A stored list wins over the default, an empty one included.
        self::assertSame([], $this->field($this->form(['default' => ['email']]), ['channels' => []])['value']);
        self::assertSame(['sms'], $this->field($this->form(['value' => ['sms']]), [])['value']);
    }

    public function testOptionLabelsMayBePhrasesOrNumbers(): void
    {
        $form = $this->form(['options' => [
            ['value' => '1', 'label' => new Phrase('Yes')],
            ['value' => '2', 'label' => 2],
        ]]);
        self::assertSame(['Yes', '2'], array_column($this->field($form, [])['options'], 'label'));
    }

    public function testValuesTheNativeGroupCannotShowKeepTheOriginalForm(): void
    {
        $cases = [
            'comma list Magento drops' => [[], ['channels' => 'email,sms']],
            'list as an object' => [[], ['channels' => ['a' => 'email']]],
            'number Knockout does not tick' => [[], ['channels' => [3]]],
            'value without an option' => [[], ['channels' => ['fax']]],
            'repeated value' => [[], ['channels' => ['sms', 'sms']]],
            'radio number' => [['multiple' => false], ['channels' => 3]],
            'radio value without an option' => [['multiple' => false], ['channels' => 'fax']],
            'radio list' => [['multiple' => false], ['channels' => ['sms']]],
        ];
        foreach ($cases as $case => [$config, $record]) {
            self::assertNull($this->fields->translate($this->form($config), $record, 'example'), $case);
        }
    }

    public function testSetsTheNativeFormCannotReproduceAreReportedByName(): void
    {
        $controls = 'form-controls-unsupported';
        $cases = [
            'option group' => [['options' => [['label' => 'Group', 'value' => self::OPTIONS]]], $controls],
            'options keyed by value' => [['options' => ['a' => ['value' => 'email', 'label' => 'Email']]], $controls],
            'option without a value' => [['options' => [['label' => 'Email']]], $controls],
            'repeated option' => [['options' => [...self::OPTIONS, ['value' => 'sms', 'label' => 'SMS']]], $controls],
            'boolean option value' => [['options' => [['value' => true, 'label' => 'Yes']]], $controls],
            'unknown multiple' => [['multiple' => 'yes'], $controls],
            'disabled' => [['disabled' => true], $controls],
            'hidden' => [['visible' => false], $controls],
            'imports' => [['imports' => ['visible' => '${ $.provider }:data.active']], $controls],
            'additional info' => [['additionalInfo' => '<b>More</b>'], $controls],
            'field template' => [['template' => 'ui/form/field'], $controls],
            'custom element' => [['component' => 'Vendor_Module/js/channels'], 'form-field-renderer-unsupported'],
            'text rule' => [['validation' => ['validate-number' => true]], 'form-field-validator-unsupported'],
            'list length' => [['validation' => ['min_text_length' => 2]], $controls],
        ];
        foreach ($cases as $case => [$config, $reason]) {
            $rejected = null;
            self::assertFalse($this->fields->supports(
                $this->form($config),
                static function (UiComponentInterface $control, string $why = '') use (&$rejected): void {
                    $rejected = [$control->getName(), $why];
                }
            ), $case);
            self::assertSame(['channels', $reason], $rejected, $case);
        }
    }

    public function testSubmissionStartsACheckboxSetAsMagentosElementDoes(): void
    {
        $submission = new UiFormSubmission();
        $set = ['formElement' => 'checkboxset', 'multiple' => true];

        self::assertSame(['sms'], $submission->startingValue($set, ['sms']));
        self::assertSame([], $submission->startingValue($set, null));
        // A stored comma list is not a list to the element: it starts empty and the form posts nothing for it.
        self::assertSame([], $submission->startingValue($set, 'email,sms'));
        self::assertSame(['email'], $submission->startingValue($set + ['default' => ['email']], 'email,sms'));
        self::assertSame(['sms'], $submission->startingValue($set + ['value' => ['sms']], null));

        $radios = ['formElement' => 'checkboxset', 'multiple' => false];
        self::assertSame('sms', $submission->startingValue($radios, 'sms'));
        self::assertSame('', $submission->startingValue($radios, null));
        self::assertSame('3', $submission->startingValue($radios + ['default' => '3'], null));
    }

    private function assertSupported(UiComponentInterface $form): void
    {
        $fail = static function (UiComponentInterface $control, string $reason = ''): void {
            self::fail('Unexpected rejection of ' . $control->getName() . ': ' . $reason);
        };
        self::assertTrue($this->fields->supports($form, $fail));
    }

    private function field(UiComponentInterface $form, array $record): array
    {
        $translated = $this->fields->translate($form, $record, 'example');
        self::assertNotNull($translated, json_encode($record));
        return $translated['groups'][0]['fields'][0];
    }

    /**
     * A form with one checkbox set, configured as Magento's definition.xml declares the element.
     */
    private function form(array $config = []): Fieldset
    {
        $field = new Field($this->context, $this->createStub(UiComponentFactory::class), [], [
            'name' => 'channels',
            'config' => $config + [
                'formElement' => 'checkboxset', 'component' => 'Magento_Ui/js/form/element/checkbox-set',
                'template' => 'ui/form/element/checkbox-set', 'elementTmpl' => '', 'multiple' => true,
                'dataScope' => 'channels', 'label' => 'Contact channels', 'dataType' => 'text',
                'options' => self::OPTIONS,
            ],
        ]);
        $general = new Fieldset($this->context, ['channels' => $field], [
            'name' => 'general',
            'config' => ['label' => 'General', 'sortOrder' => 10],
            'js_config' => ['component' => 'Magento_Ui/js/form/components/fieldset'],
        ]);
        return new Fieldset($this->context, ['general' => $general]);
    }
}
