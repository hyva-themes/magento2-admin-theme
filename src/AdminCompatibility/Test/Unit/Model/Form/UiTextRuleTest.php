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
use Hyva\AdminCompatibility\Model\Form\PatternValidation;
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
 * Magento_Ui's validate-greater-than-zero on a stock text input: the shared field enforces it (a number input with
 * legacy-form.js checking Magento's exclusive rule), so it needs no registered validator.
 */
#[AllowMockObjectsWithoutExpectations]
class UiTextRuleTest extends TestCase
{
    /** @var ContextInterface */
    private ContextInterface $context;

    /** @var FieldExtensions */
    private FieldExtensions $extensions;

    /** @var UiFields */
    private UiFields $fields;

    protected function setUp(): void
    {
        $this->context = $this->createStub(ContextInterface::class);
        $files = $this->createStub(FileSystem::class);
        $files->method('getStaticFileName')->willReturn(false);
        $auth = $this->createStub(AuthorizationInterface::class);
        $auth->method('isAllowed')->willReturn(true);
        $this->extensions = new FieldExtensions(
            $files,
            $this->createStub(Validator::class),
            new TextFieldPresentation(new StaticTemplate($files, $this->createStub(File::class))),
            $auth,
            [],
            ['vendor-sku' => new PatternValidation('[A-Z]+', 'Use capital letters.')]
        );
        $this->fields = (new ObjectManager($this))->getObject(UiFields::class, [
            'extensions' => $this->extensions,
            'behavior' => new FieldBehavior(),
        ]);
    }

    public function testGreaterThanZeroOnATextInputIsNative(): void
    {
        $form = $this->form(['validation' => ['validate-greater-than-zero' => true, 'required-entry' => true]]);
        $fail = static function (UiComponentInterface $control, string $reason = '', array $detail = []): void {
            self::fail('Unexpected rejection of ' . $control->getName() . ': ' . $reason . ' ' . json_encode($detail));
        };
        self::assertTrue($this->fields->supports($form, $fail));

        $field = $this->fields->translate($form, ['qty' => '2'], 'example')['groups'][0]['fields'][0];
        self::assertSame(['validate-greater-than-zero' => true, 'required-entry' => true], $field['validation']);
        self::assertSame('2', $field['value']);
    }

    public function testSwitchedOffRuleDoesNotReachTheTemplate(): void
    {
        $form = $this->form(['validation' => ['validate-greater-than-zero' => false]]);
        $field = $this->fields->translate($form, ['qty' => '0'], 'example')['groups'][0]['fields'][0];
        self::assertSame([], $field['validation']);
    }

    public function testRuleOnAnotherElementKeepsTheOriginalForm(): void
    {
        $rejected = null;
        $form = $this->form([
            'formElement' => 'textarea', 'component' => 'Magento_Ui/js/form/element/textarea',
            'validation' => ['validate-greater-than-zero' => true],
        ]);
        $reject = static function (
            UiComponentInterface $control,
            string $reason = '',
            array $detail = []
        ) use (&$rejected): void {
            $rejected = [$reason, $detail];
        };
        self::assertFalse($this->fields->supports($form, $reject));
        self::assertSame(['form-field-validator-unsupported', ['rule' => 'validate-greater-than-zero']], $rejected);
    }

    public function testRuleCannotJoinARegisteredPatternBecauseTheInputBecomesANumber(): void
    {
        self::assertSame(
            ['nativePattern' => '[A-Z]+', 'nativePatternMessage' => 'Use capital letters.'],
            $this->extensions->validation('input', ['vendor-sku' => true], ['required-entry'])
        );
        self::assertNull($this->extensions->validation(
            'input',
            ['vendor-sku' => true, 'validate-greater-than-zero' => true],
            ['required-entry', 'validate-greater-than-zero']
        ));
    }

    private function form(array $config): Fieldset
    {
        $field = new Field($this->context, $this->createStub(UiComponentFactory::class), [], [
            'name' => 'qty',
            'config' => $config + [
                'formElement' => 'input', 'component' => 'Magento_Ui/js/form/element/abstract',
                'template' => 'ui/form/field', 'dataScope' => 'qty', 'label' => 'Quantity', 'dataType' => 'text',
            ],
        ]);
        $general = new Fieldset($this->context, ['qty' => $field], [
            'name' => 'general',
            'config' => ['label' => 'General', 'sortOrder' => 10],
            'js_config' => ['component' => 'Magento_Ui/js/form/components/fieldset'],
        ]);
        return new Fieldset($this->context, ['general' => $general]);
    }
}
