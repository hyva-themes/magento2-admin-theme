<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Config;

use Hyva\AdminCompatibility\Model\Config\LockedRows;
use Hyva\AdminCompatibility\Model\Config\PaymentSection;
use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Hyva\AdminCompatibility\Model\Config\PreparedFormFactory;
use Hyva\AdminCompatibility\Model\Config\Renderer\FieldRendererInterface;
use Hyva\AdminCompatibility\Model\Config\RendererRegistry;
use Hyva\AdminCompatibility\Model\Config\SectionForm;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Config\Model\Config\Structure;
use Magento\Framework\Data\Form\Element\Select;
use Magento\Framework\Escaper;
use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\TestCase;

class SectionFormTest extends TestCase
{
    public function testARecoveredDraftsValuesDecideWhatIsPrintedHidden(): void
    {
        $rule = [['id' => 'web_group_switch', 'values' => ['1'], 'negative' => false]];
        $section = [
            'groups' => [[
                'kind' => 'group', 'id' => 'web_group', 'depends' => [], 'dependencyHidden' => false, 'items' => [
                    // Saved as Yes, recovered from the draft as No.
                    ['kind' => 'field', 'id' => 'web_group_switch', 'value' => '0', 'depends' => [], 'dependencyHidden' => false],
                    ['kind' => 'field', 'id' => 'web_group_detail', 'value' => 'x', 'depends' => $rule, 'dependencyHidden' => false],
                ],
            ]],
            'locked' => ['web_group' => [
                ['kind' => 'locked', 'id' => 'web_group_wide', 'depends' => $rule, 'dependencyHidden' => false, 'before' => null],
            ]],
        ];

        $judged = $this->form()->judgeDependencies($section);

        $this->assertFalse($judged['groups'][0]['items'][0]['dependencyHidden']);
        $this->assertTrue($judged['groups'][0]['items'][1]['dependencyHidden']);
        $this->assertTrue($judged['locked']['web_group'][0]['dependencyHidden']);
    }

    public function testAGroupLegendWithMarkupSplitsIntoATitleAndADescription(): void
    {
        $this->assertSame(
            ['PayPal All-in-One Payment Solutions', 'Accept and process credit cards and PayPal payments.'],
            SectionForm::splitLegend('PayPal All-in-One Payment Solutions&nbsp;<i>Accept and process credit cards and PayPal payments.</i>')
        );
        $this->assertSame(['Country Options', ''], SectionForm::splitLegend('Country Options'));
        $this->assertSame(['Fish & Chips', ''], SectionForm::splitLegend('Fish &amp; Chips'));
        $this->assertSame(['Bold title', ''], SectionForm::splitLegend('<b>Bold title</b>'));
    }

    public function testValidateSelectMakesAChoiceRequiredAsOnMagentosLegacyForms(): void
    {
        $passThrough = $this->createStub(FieldRendererInterface::class);
        $passThrough->method('translate')
            ->willReturnCallback(static fn ($element, $form, array $field): array => $field);
        $types = ['text' => $passThrough, 'select' => $passThrough, 'multiselect' => $passThrough];
        $renderers = new RendererRegistry(
            $this->createStub(FallbackDiagnostics::class),
            $this->createStub(ObjectManagerInterface::class),
            $types
        );
        $form = new SectionForm(
            $this->createStub(Structure::class),
            $renderers,
            $this->createStub(PreparedFormFactory::class),
            $this->createStub(PaymentSection::class),
            $this->createStub(FallbackDiagnostics::class),
            $this->createStub(LockedRows::class)
        );
        $required = fn (string $type, string $validate): bool
            => $this->translateField($form, $type, $validate)['required'];

        self::assertTrue($required('select', 'validate-select'));
        self::assertTrue($required('multiselect', 'validate-select'));
        // On a text field the rule still refuses an empty value (config.js), but it is not a choice to mark.
        self::assertFalse($required('text', 'validate-select'));
        self::assertTrue($required('text', 'required-entry'));
        self::assertTrue($required('text', 'required-number'));
        self::assertFalse($required('text', 'ipv4'));
        $identifier = $this->translateField($form, 'text', 'validate-identifier');
        self::assertSame(['validate-identifier'], $identifier['validation']);
    }

    private function translateField(SectionForm $form, string $type, string $validate): array
    {
        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnArgument(0);
        $element = (new \ReflectionClass(Select::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty($element, '_escaper'))->setValue($element, $escaper);
        $element->setForm($this->createStub(PreparedForm::class));
        $element->setId('vendor_group_field');
        $element->setData('name', 'groups[group][fields][field][value]');
        $element->setData('field_config', [
            'id' => 'field', 'path' => 'vendor/group', 'type' => $type, 'validate' => $validate,
        ]);
        $field = (new \ReflectionMethod($form, 'getField'))
            ->invoke($form, $element, $this->createStub(PreparedForm::class));
        self::assertIsArray($field);

        return $field;
    }

    private function form(): SectionForm
    {
        return new SectionForm(
            $this->createStub(Structure::class),
            $this->createStub(RendererRegistry::class),
            $this->createStub(PreparedFormFactory::class),
            $this->createStub(PaymentSection::class),
            $this->createStub(FallbackDiagnostics::class),
            $this->createStub(LockedRows::class)
        );
    }
}
