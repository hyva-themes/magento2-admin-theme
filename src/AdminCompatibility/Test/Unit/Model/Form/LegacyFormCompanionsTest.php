<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Form;

use Hyva\AdminCompatibility\Model\Form\AttributeInputTypesCompanion;
use Hyva\AdminCompatibility\Model\Form\LegacyFormExtensions;
use Hyva\AdminCompatibility\Model\Form\LegacyFormRejected;
use Hyva\AdminCompatibility\Model\Form\LegacyPreparedFields;
use Magento\Framework\Data\Form;
use Magento\Framework\View\Element\Template;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class LegacyFormCompanionsTest extends TestCase
{
    private const TEMPLATE = 'Vendor_Attributes::attribute/js.phtml';

    public function testPreparedFieldsAreFoundAndChangedByTheirHtmlId(): void
    {
        $prepared = $this->prepared(['frontend_input' => [], 'sort_order' => []]);
        self::assertSame('legacy-form-a-b_c', LegacyPreparedFields::id('a.b_c'));
        self::assertSame('sort_order', LegacyPreparedFields::find($prepared, 'sort_order')['scope']);
        self::assertNull(LegacyPreparedFields::find($prepared, 'missing'));

        $prepared = LegacyPreparedFields::update($prepared, 'sort_order', static fn (array $field): array => ['value' => '7'] + $field);
        $prepared = LegacyPreparedFields::depend($prepared, 'fields', ['source' => 'frontend_input', 'cases' => []]);
        self::assertSame('7', LegacyPreparedFields::find($prepared, 'sort_order')['value']);
        self::assertCount(1, $prepared['dependencies']['fields']);
    }

    public function testInputTypesBecomeFieldOptionAndRequiredRules(): void
    {
        $companion = new AttributeInputTypesCompanion(
            AttributeScriptFake::class,
            self::TEMPLATE,
            ['max_file_size'],
            ['date_range_min'],
            ['min_text_length'],
            true
        );
        $block = $this->block();
        self::assertSame(['onchange' => 'setFormsToUseInRequired()'], $companion->scripts($block)['is_required']);

        $prepared = $companion->apply($block, $this->prepared([
            'frontend_input' => [], 'default_value_text' => [], 'default_value_date' => [], 'multiline_count' => [],
            'max_file_size' => [], 'date_range_min' => [], 'min_text_length' => [],
            'input_validation' => ['options' => [['value' => '', 'label' => 'None']]],
            'is_visible' => [], 'is_required' => [], 'used_in_forms' => [],
        ]), $this->createStub(Form::class));

        [$types, $length] = $prepared['dependencies']['fields'];
        self::assertSame('frontend_input', $types['source']);
        self::assertSame([
            '#legacy-form-default_value_text' => 'show',
            '#legacy-form-default_value_date' => 'hide',
            '#legacy-form-multiline_count' => 'on',
            '#legacy-form-max_file_size' => 'hide',
            '#legacy-form-date_range_min' => 'hide',
            '#legacy-form-input_validation' => 'show',
        ], $types['cases']['multiline']);
        self::assertSame('hide', $types['cases']['file']['#legacy-form-input_validation']);
        self::assertSame('show', $types['cases']['file']['#legacy-form-max_file_size']);
        self::assertSame('show', $types['cases']['date']['#legacy-form-date_range_min']);
        self::assertSame(['' => ['#legacy-form-min_text_length' => 'hide']], $length['cases']);

        // The page lists every validation the script knows; the rule keeps the input type's own.
        self::assertSame(
            ['', 'alpha', 'date'],
            array_column(LegacyPreparedFields::find($prepared, 'input_validation')['options'], 'value')
        );
        self::assertSame([
            ['source' => 'frontend_input', 'target' => 'input_validation', 'cases' => ['multiline' => ['alpha'], 'date' => ['date']]],
        ], $prepared['dependencies']['options']);
        self::assertSame([
            ['target' => '#legacy-form-used_in_forms', 'when' => ['is_visible' => ['1'], 'is_required' => ['1']]],
        ], $prepared['dependencies']['required']);
    }

    public function testAnotherScriptBlockOrMissingFieldRejects(): void
    {
        $companion = new AttributeInputTypesCompanion(AttributeScriptFake::class, self::TEMPLATE, requiredForms: true);
        $block = $this->block();
        $block->setTemplate('Vendor_Attributes::other.phtml');
        try {
            $companion->scripts($block);
            self::fail('Expected a rejection');
        } catch (LegacyFormRejected $rejection) {
            self::assertSame('form.legacy.layout_companions', $rejection->reason);
        }

        $this->expectExceptionObject(new LegacyFormRejected('form.legacy.layout_companions'));
        $companion->apply($this->block(), $this->prepared(['frontend_input' => []]), $this->createStub(Form::class));
    }

    public function testRenderingDeclarationsNameTheMethodTheyAllow(): void
    {
        $extensions = new LegacyFormExtensions(renderers: ['Vendor\\Main::_afterToHtml' => true]);
        self::assertTrue($extensions->allowsRendering('Vendor\\Main', '_afterToHtml'));
        self::assertFalse($extensions->allowsRendering('Vendor\\Main', 'toHtml'));
        self::assertFalse($extensions->allowsRendering('Vendor\\Other', '_afterToHtml'));
    }

    private function block(): AttributeScriptFake
    {
        $block = (new ReflectionClass(AttributeScriptFake::class))->newInstanceWithoutConstructor();
        $block->setTemplate(self::TEMPLATE);
        return $block;
    }

    /**
     * @param array<string, array> $fields HTML ID => extra field data
     */
    private function prepared(array $fields): array
    {
        $group = [];
        foreach ($fields as $id => $field) {
            $group[] = $field + ['id' => LegacyPreparedFields::id($id), 'scope' => $id, 'name' => $id, 'type' => 'text'];
        }
        return ['groups' => [['label' => 'Properties', 'fields' => $group]], 'hidden' => []];
    }
}

// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses
class AttributeScriptFake extends Template
{
    public function getAttributeInputTypes(): array
    {
        return [
            'multiline' => ['default_value' => 'text', 'validate_filters' => ['alpha']],
            'date' => ['default_value' => 'date', 'validate_filters' => ['date']],
            'file' => ['validate_types' => ['max_file_size']],
        ];
    }

    public function getValidateFiltersJson(): string
    {
        return '{"alpha":"Letters","date":"Date"}';
    }

    public function getFilteTypesJson(): string
    {
        return '{}';
    }
}
