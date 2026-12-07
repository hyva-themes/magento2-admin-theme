<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Form;

use Hyva\AdminCompatibility\Model\Form\FieldExtensions;
use Hyva\AdminCompatibility\Model\Form\LegacyElementAdapterInterface;
use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Hyva\AdminCompatibility\Model\Form\LegacyFormElements;
use Hyva\AdminCompatibility\Model\Form\LegacyFormExtensions;
use Hyva\AdminCompatibility\Model\Form\LegacyFormRejected;
use Hyva\AdminCompatibility\Model\Form\UseDefaultElementRenderer;
use Magento\Framework\Data\Form;
use Magento\Framework\Data\Form\Element;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Renderer\RendererInterface;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\Escaper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class LegacyFormElementsTest extends TestCase
{
    private Form $form;

    protected function setUp(): void
    {
        $this->form = $this->createStub(Form::class);
    }

    public function testStockFieldsetIsReadWithItsOriginalNamesValuesAndRules(): void
    {
        $fieldset = $this->fieldset('base_fieldset', 'Rate Information', [
            $this->element(Element\Hidden::class, 'rate_id', ['name' => 'rate_id', 'value' => '4']),
            $this->element(Element\Text::class, 'points', [
                'name' => 'rate[value]', 'label' => 'Points', 'value' => '25',
                'class' => 'input-text required-entry validate-number maximum-length-10',
                'note' => 'Whole points<br/>only',
            ]),
            $this->element(Element\Select::class, 'website', [
                'name' => 'rate[website_id]', 'label' => 'Website', 'value' => 1,
                'values' => [['value' => 0, 'label' => 'All Websites'], ['value' => 1, 'label' => 'Main Website']],
            ]),
            $this->element(Element\Multiselect::class, 'groups', [
                'name' => 'groups', 'label' => 'Groups', 'value' => '1,2', 'disabled' => true,
                'values' => [['value' => 1, 'label' => 'General'], ['value' => 2, 'label' => 'Wholesale']],
            ]),
            $this->element(Element\Checkbox::class, 'active', ['name' => 'is_active', 'value' => '1', 'checked' => true]),
            $this->element(Element\Label::class, 'created', ['name' => 'created_at', 'label' => 'Created', 'value' => 'Today']),
        ]);

        $translated = $this->elements()->translate($this->formWith([$fieldset]), 'Main');

        [$group] = $translated['groups'];
        self::assertSame('Main', $group['label']);
        self::assertSame(
            ['rate_id', 'rate[value]', 'rate[website_id]', 'groups', 'groups_disabled', 'is_active', ''],
            array_column($group['fields'], 'name')
        );
        [$id, $points, $website, $groups, $marker, $active, $created] = $group['fields'];
        self::assertSame(['hidden', '4'], [$id['type'], $id['value']]);
        self::assertSame(['text', '25', true], [$points['type'], $points['value'], $points['required']]);
        self::assertEquals(['max_text_length' => 10, 'validate-number' => true], $points['validation']);
        self::assertSame("Whole points\nonly", $points['notice']);
        self::assertSame(['select', '1'], [$website['type'], $website['value']]);
        self::assertSame(['multiselect', ['1', '2'], true], [$groups['type'], $groups['value'], $groups['disabled']]);
        self::assertSame('hidden', $marker['type']);
        self::assertSame(['1', '', '1'], [$active['valueMap']['true'], $active['valueMap']['false'], $active['value']]);
        self::assertSame(['Today', true], [$created['value'], $created['displayText']]);
    }

    public function testDeclarationsTranslateVendorElementsAndRenderers(): void
    {
        $adapter = new class implements LegacyElementAdapterInterface {
            public function translate(AbstractElement $element, LegacyFormElements $elements): ?array
            {
                return [['type' => 'text', 'name' => 'range[from]', 'id' => 'from'] + $elements->field($element, 'text')];
            }
        };
        $renderer = $this->createStub(RendererInterface::class);
        $elements = $this->elements(new LegacyFormExtensions([
            VendorTextElement::class => ['as' => 'text'],
            $renderer::class => ['as' => 'default'],
            VendorRangeElement::class => $adapter,
            VendorNoteElement::class => ['ignore' => true],
        ]));

        $vendor = $this->element(VendorTextElement::class, 'code', ['name' => 'code', 'value' => 'QA-1']);
        $vendor->setRenderer($renderer);
        self::assertSame(['code', 'QA-1'], [$elements->element($vendor)[0]['name'], $elements->element($vendor)[0]['value']]);
        $range = $this->element(VendorRangeElement::class, 'range', ['name' => 'range', 'value' => '3']);
        self::assertSame('range[from]', $elements->element($range)[0]['name']);
        self::assertSame([], $elements->element($this->element(VendorNoteElement::class, 'hint', [])));
    }

    public function testRangeAndForbiddenExtensionRulesBecomeExactPatterns(): void
    {
        $elements = $this->elements();
        [$range] = $elements->element($this->element(Element\Text::class, 'lines', [
            'name' => 'multiline_count', 'class' => 'validate-digits-range digits-range-2-4',
        ]));
        self::assertSame('\s*0*(?:4|3|2)(?:\.0*)?\s*', $range['nativePattern']);
        $pattern = '/\A(?:' . $range['nativePattern'] . ')\z/';
        self::assertSame([1, 1, 0, 0], array_map(static fn (string $value) => preg_match($pattern, $value), ['3', ' 04.0', '5', '1']));

        [$extensions] = $elements->element($this->element(Element\Text::class, 'file_extensions', [
            'name' => 'file_extensions', 'class' => 'validate-forbidden-extensions', 'data-validation-params' => 'php,exe',
        ]));
        $pattern = '/\A(?:' . $extensions['nativePattern'] . ')\z/';
        // Magento splits on commas and compares each part exactly: no trimming, case kept.
        self::assertSame(
            [1, 0, 0, 1, 1, 1],
            array_map(static fn (string $value) => preg_match($pattern, $value), ['jpg,png', 'jpg,php', 'exe', 'jpg, php', 'PHP', 'phpx'])
        );
        self::assertStringEndsWith('php,exe', $extensions['nativePatternMessage']);
    }

    public function testSelectWithoutValueSelectsTheOptionMagentoMarks(): void
    {
        // Magento marks every option equal to the value in PHP's loose comparison, and the browser keeps the last.
        [$field] = $this->elements()->element($this->element(Element\Select::class, 'passive', [
            'name' => 'passive', 'values' => [['value' => 1, 'label' => 'Yes'], ['value' => 0, 'label' => 'No']],
        ]));
        self::assertSame('0', $field['value']);
    }

    public function testImageKeepsItsPreviewAndDeleteCheckboxNames(): void
    {
        $image = $this->element(Element\Image::class, 'image', ['name' => 'wrapping[image]', 'value' => 'w/q&amp;a.png']);
        $urls = $this->createStub(\Magento\Framework\UrlInterface::class);
        $urls->method('getBaseUrl')->willReturn('https://example.test/media/');
        (new ReflectionClass(Element\Image::class))->getProperty('_urlBuilder')->setValue($image, $urls);
        [$field] = $this->elements()->element($image);
        self::assertSame(['', true], [$field['value'], $field['upload']]);
        self::assertSame([
            'url' => 'https://example.test/media/w/q&amp;a.png',
            'value' => 'w/q&a.png',
            'valueName' => 'wrapping[image][value]',
            'deleteName' => 'wrapping[image][delete]',
        ], $field['parameters']['stored']);
    }

    public function testUseDefaultRendererAddsTheCheckboxItsTemplatePrints(): void
    {
        $renderer = new UseDefaultRendererFake();
        $declared = new UseDefaultElementRenderer('Vendor_Module::element.phtml', '{suffix}[{name}][is_default]', '1');
        $elements = $this->elements(new LegacyFormExtensions([UseDefaultRendererFake::class => $declared]));
        $form = (new ReflectionClass(Form::class))->newInstanceWithoutConstructor();
        $form->setData('field_name_suffix', 'event');
        $element = $this->element(Element\Text::class, 'sort', ['name' => 'sort_order', 'value' => '3', 'disabled' => true]);
        $element->setForm($form);
        $element->setRenderer($renderer);

        [$field] = $elements->element($element);
        self::assertFalse($field['disabled']);
        // As the catalog event template prints it: the suffix, then the element name (which carries the suffix too).
        self::assertSame(['event[event[sort_order]][is_default]', '1', true], [
            $field['inherit']['name'], $field['inherit']['value'], $field['inherit']['checked'],
        ]);

        $renderer->display = false;
        self::assertArrayNotHasKey('inherit', $elements->element($element)[0]);
        $renderer->template = 'Other_Module::element.phtml';
        $this->expectExceptionObject(new LegacyFormRejected('form.legacy.element_renderer'));
        $elements->element($element);
    }

    #[DataProvider('rejections')]
    public function testUnsupportedElementsRejectTheFormWithTheirReason(string $reason, \Closure $element): void
    {
        try {
            $this->elements()->element($element($this));
            self::fail('Expected ' . $reason);
        } catch (LegacyFormRejected $rejection) {
            self::assertSame($reason, $rejection->reason);
        }
    }

    public static function rejections(): array
    {
        $text = static fn (array $data) => static fn (self $test) => $test->element(Element\Text::class, 'field', $data + ['name' => 'field']);
        return [
            'unknown class' => ['form.legacy.element_type', static fn (self $test) => $test->element(VendorTextElement::class, 'field', ['name' => 'field'])],
            'custom renderer' => ['form.legacy.element_renderer', static function (self $test) {
                $element = $test->element(Element\Text::class, 'field', ['name' => 'field']);
                return $element->setRenderer($test->createStub(RendererInterface::class));
            }],
            'upload' => ['form.legacy.element_upload', static fn (self $test) => $test->element(Element\File::class, 'file', ['name' => 'file'])],
            'read-only image' => ['form.legacy.element_upload', static fn (self $test) => $test->element(Element\Image::class, 'image', [
                'name' => 'image', 'readonly' => true,
            ])],
            'wide digits range' => ['form.legacy.validator', $text(['class' => 'validate-digits-range digits-range-1-1000'])],
            'forbidden extensions with a pattern character' => ['form.legacy.validator', $text([
                'class' => 'validate-forbidden-extensions', 'data-validation-params' => 'php,ph.p',
            ])],
            'markup before' => ['form.legacy.element_html', $text(['before_element_html' => '<span>x</span>'])],
            'link in note' => ['form.legacy.element_html', $text(['note' => 'See <a href="/help">help</a>'])],
            'script attribute' => ['form.legacy.element_script', $text(['onchange' => 'toggle()'])],
            'hidden by style' => ['form.legacy.element_style', $text(['style' => 'display:none'])],
            'unsupported name' => ['form.legacy.element_name', $text(['name' => 'field name'])],
            'no name' => ['form.legacy.element_name', static fn (self $test) => $test->element(Element\Hidden::class, 'field', [])],
            'array value' => ['form.legacy.element_value', $text(['value' => ['a']])],
            'unchecked radios' => ['form.legacy.element_value', static fn (self $test) => $test->element(Element\Radios::class, 'mode', [
                'name' => 'mode', 'values' => [['value' => 'a', 'label' => 'A']],
            ])],
            'unreadable options' => ['form.legacy.element_options', static fn (self $test) => $test->element(Element\Select::class, 'mode', [
                'name' => 'mode', 'values' => 'a',
            ])],
            'date with time' => ['form.legacy.element_date', static fn (self $test) => $test->element(Element\Date::class, 'from', [
                'name' => 'from', 'time_format' => 'HH:mm',
            ])],
            'unknown rule' => ['form.legacy.validator', $text(['class' => 'validate-vendor-code'])],
            'length rule without a length' => ['form.legacy.validator', $text(['class' => 'validate-length'])],
        ];
    }

    public function testDeclarationsCannotHideInputsOrReturnUnusableFields(): void
    {
        $adapter = new class implements LegacyElementAdapterInterface {
            public function translate(AbstractElement $element, LegacyFormElements $elements): ?array
            {
                return [['name' => 'range']];
            }
        };
        $elements = $this->elements(new LegacyFormExtensions([
            VendorRangeElement::class => $adapter,
            VendorNoteElement::class => ['ignore' => true],
        ]));
        foreach ([
            'form.legacy.element_adapter' => $this->element(VendorRangeElement::class, 'range', ['name' => 'range']),
            'form.legacy.element_ignored' => $this->element(VendorNoteElement::class, 'hint', ['name' => 'hint']),
        ] as $reason => $element) {
            try {
                $elements->element($element);
                self::fail('Expected ' . $reason);
            } catch (LegacyFormRejected $rejection) {
                self::assertSame($reason, $rejection->reason);
            }
        }
    }

    public function testLooseHiddenInputsAndHiddenOnlyFieldsetsArePostedWithoutAGroup(): void
    {
        $translated = $this->elements()->translate($this->formWith([
            $this->element(Element\Hidden::class, 'id', ['name' => 'id', 'value' => '7']),
            $this->fieldset('keys', 'Keys', [$this->element(Element\Hidden::class, 'key', ['name' => 'key', 'value' => 'k'])]),
            $this->element(Element\Text::class, 'code', ['name' => 'code', 'value' => 'QA-3']),
        ]));
        self::assertSame(['id', 'key'], array_column($translated['hidden'], 'name'));
        self::assertSame([['', ['code']]], array_map(
            static fn (array $group): array => [$group['label'], array_column($group['fields'], 'name')],
            $translated['groups']
        ));
    }

    public function testFieldsetWithExtraMarkupRejects(): void
    {
        $fieldset = $this->fieldset('extra', 'Extra', []);
        $fieldset->setData('header_bar', '<button>Add</button>');
        try {
            $this->elements()->translate($this->formWith([$fieldset]));
            self::fail('Expected form.legacy.fieldset');
        } catch (LegacyFormRejected $rejection) {
            self::assertSame('form.legacy.fieldset', $rejection->reason);
        }
    }

    public function element(string $class, string $id, array $data): AbstractElement
    {
        /** @var AbstractElement $element */
        $element = (new ReflectionClass($class))->newInstanceWithoutConstructor();
        (new ReflectionClass(AbstractElement::class))->getProperty('_escaper')->setValue($element, new Escaper());
        $element->setForm($this->form);
        $element->setId($id);
        $element->addData($data + ['html_id' => $id]);
        return $element;
    }

    private function fieldset(string $id, string $legend, array $children): Element\Fieldset
    {
        /** @var Element\Fieldset $fieldset */
        $fieldset = $this->element(Element\Fieldset::class, $id, ['legend' => $legend]);
        (new ReflectionClass(Element\AbstractElement::class))->getProperty('_elements')->setValue($fieldset, $children);
        return $fieldset;
    }

    private function formWith(array $elements): Form
    {
        $form = $this->createStub(Form::class);
        $form->method('getElements')->willReturn($elements);
        return $form;
    }

    private function elements(?LegacyFormExtensions $extensions = null): LegacyFormElements
    {
        $fields = $this->createStub(FieldExtensions::class);
        $fields->method('validation')->willReturn(null);
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('getDateFormatWithLongYear')->willReturn('M/d/yyyy');
        $locale = $this->createStub(ResolverInterface::class);
        $locale->method('getLocale')->willReturn('en_US');
        return new LegacyFormElements($extensions ?? new LegacyFormExtensions(), $fields, new LegacyFields(), $timezone, $locale);
    }
}

// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses
class VendorTextElement extends Element\Text
{
}

class VendorRangeElement extends Element\Text
{
}

class VendorNoteElement extends Element\Note
{
}

class UseDefaultRendererFake implements RendererInterface
{
    public string $template = 'Vendor_Module::element.phtml';
    public bool $display = true;
    protected $_element;

    public function render(AbstractElement $element)
    {
        return '';
    }

    public function getTemplate(): string
    {
        return $this->template;
    }

    public function canDisplayUseDefault(): bool
    {
        return $this->display && $this->_element instanceof AbstractElement;
    }

    public function usedDefault(): bool
    {
        return true;
    }

    public function getAttributeCode(): string
    {
        return 'sort_order';
    }
}
