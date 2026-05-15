<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Test\Unit\Component;

use Hyva\AdminThemeNext\Component\ComponentResolver;
use Magento\Ui\Component\Container as UiContainer;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Pure-transform tests for {@see ComponentResolver}'s EAV `customAttributes`
 * unwrap pass.
 *
 * The product form (and other EAV-aware forms — customer address fieldsets,
 * custom modules using the same pattern) injects attributes from the
 * attribute set via the EAV modifier. Each attribute is wrapped in a
 * `container_<code>` `Magento\Ui\Component\Container` whose sole purpose is
 * layout glue; the actual `Field` carrying the `formElement` (derived
 * upstream from the attribute's `frontend_input` by Magento's
 * `Mapper\FormElement`) lives one level deeper.
 *
 * These tests assert the resolver unwraps that shape so each attribute lands
 * as a flat field entry on the parent fieldset — with `formElement`,
 * `validation`, label, and dataScope intact — and that unsupported / unusual
 * shapes degrade to a stub rather than crashing the resolve.
 *
 * Tests use reflection to call `collectFieldsets()` directly, bypassing
 * Magento DI. Mocked components stand in for the live UI component tree.
 */
class ComponentResolverCustomAttributesTest extends TestCase
{
    /**
     * Representative slice of frontend_input types the EAV modifier emits on
     * the product form, paired with the `formElement` Magento's mapper
     * applies upstream. Tests the resolver respects the upstream mapping and
     * doesn't drop or rewrite it.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function frontendInputMappingProvider(): array
    {
        return [
            'text -> input'            => ['text', 'input', 'text'],
            'textarea -> textarea'     => ['textarea', 'textarea', 'text'],
            'select -> select'         => ['select', 'select', 'select'],
            'multiselect -> multiselect' => ['multiselect', 'multiselect', 'select'],
            'boolean -> checkbox'      => ['boolean', 'checkbox', 'boolean'],
            'date -> date'             => ['date', 'date', 'date'],
            'datetime -> date'         => ['datetime', 'date', 'date'],
            'price -> input'           => ['price', 'input', 'price'],
            'weight -> input'          => ['weight', 'input', 'weight'],
            // Unsupported / heavy types still surface as field entries —
            // template-map decides whether to render or stub.
            'image -> image'           => ['image', 'image', 'image'],
            'gallery -> image'         => ['gallery', 'image', 'gallery'],
            'swatch_visual'            => ['swatch_visual', 'swatch_visual', 'select'],
            'swatch_text'              => ['swatch_text', 'swatch_text', 'select'],
        ];
    }

    /**
     * @dataProvider frontendInputMappingProvider
     */
    public function testUnwrappedAttributeCarriesUpstreamFormElement(
        string $frontendInput,
        string $formElement,
        string $dataType
    ): void {
        $resolver = $this->makeResolver();

        $attributeCode = $frontendInput . '_attr';
        $field = $this->makeField($attributeCode, [
            'label'       => 'Test ' . $frontendInput,
            'formElement' => $formElement,
            'dataType'    => $dataType,
            'componentType' => 'field',
        ]);
        $container = $this->makeContainer('container_' . $attributeCode, [$field]);
        $fieldset = $this->makeFieldset('product-details', 'Product Details', [$container]);
        $parent = $this->makeFieldset('product_form', 'Product Form', [$fieldset]);

        $result = $this->callCollectFieldsets($resolver, $parent);

        $this->assertCount(1, $result, 'one resolved fieldset expected');
        $this->assertSame('product-details', $result[0]['name']);
        $this->assertTrue($result[0]['has_fields'], 'fieldset must surface as having fields');

        $this->assertCount(1, $result[0]['fields']);
        $fieldEntry = $result[0]['fields'][0];
        $this->assertSame($attributeCode, $fieldEntry['code']);
        $this->assertSame($formElement, $fieldEntry['formElement']);
        $this->assertSame($dataType, $fieldEntry['dataType']);
        $this->assertSame('Test ' . $frontendInput, $fieldEntry['label']);

        // The flat `children` list must also include the field entry so the
        // tabbed-layout template (which walks `section.children`) renders it.
        $this->assertSame('field', $result[0]['children'][0]['type']);
        $this->assertSame($attributeCode, $result[0]['children'][0]['config']['code']);
    }

    public function testValidationRulesPropagateFromAttributeFieldToFieldEntry(): void
    {
        $resolver = $this->makeResolver();

        $field = $this->makeField('name', [
            'label'       => 'Product Name',
            'formElement' => 'input',
            'dataType'    => 'text',
            'componentType' => 'field',
            'validation'  => [
                'required-entry'   => true,
                'max_text_length'  => '255',
            ],
        ]);
        $container = $this->makeContainer('container_name', [$field]);
        $fieldset = $this->makeFieldset('product-details', 'Product Details', [$container]);
        $parent = $this->makeFieldset('product_form', 'Product Form', [$fieldset]);

        $result = $this->callCollectFieldsets($resolver, $parent);

        $field = $result[0]['fields'][0];
        $this->assertSame(
            ['required-entry' => true, 'max_text_length' => '255'],
            $field['validation']
        );
        // Required flag derives from `validation.required-entry` (matches
        // existing extractFieldConfig contract — issue #02's evaluator
        // consumes the validation array directly, but downstream consumers
        // also rely on the boolean `required` flag).
        $this->assertTrue($field['required']);
    }

    public function testMultipleAttributesInOneFieldsetLandSideBySide(): void
    {
        $resolver = $this->makeResolver();

        $name = $this->makeField('name', ['formElement' => 'input', 'dataType' => 'text', 'componentType' => 'field']);
        $sku = $this->makeField('sku', ['formElement' => 'input', 'dataType' => 'text', 'componentType' => 'field']);
        $price = $this->makeField('price', ['formElement' => 'input', 'dataType' => 'price', 'componentType' => 'field']);

        $containers = [
            $this->makeContainer('container_name', [$name]),
            $this->makeContainer('container_sku', [$sku]),
            $this->makeContainer('container_price', [$price]),
        ];
        $fieldset = $this->makeFieldset('product-details', 'Product Details', $containers);
        $parent = $this->makeFieldset('product_form', 'Product Form', [$fieldset]);

        $result = $this->callCollectFieldsets($resolver, $parent);

        $codes = array_map(static fn (array $f): string => $f['code'], $result[0]['fields']);
        $this->assertSame(['name', 'sku', 'price'], $codes);
        $this->assertCount(3, $result[0]['children']);
        foreach ($result[0]['children'] as $entry) {
            $this->assertSame('field', $entry['type']);
        }
    }

    public function testContainerWithMultipleInnerFieldsSurfacesAllOfThem(): void
    {
        // Mirrors the product form's `container_news_from_date` which holds
        // both `news_from_date` and `news_to_date` Fields side by side.
        $resolver = $this->makeResolver();

        $from = $this->makeField('news_from_date', ['formElement' => 'date', 'dataType' => 'date', 'componentType' => 'field']);
        $to = $this->makeField('news_to_date', ['formElement' => 'date', 'dataType' => 'date', 'componentType' => 'field']);
        $container = $this->makeContainer('container_news_from_date', [$from, $to]);
        $fieldset = $this->makeFieldset('product-details', 'Product Details', [$container]);
        $parent = $this->makeFieldset('product_form', 'Product Form', [$fieldset]);

        $result = $this->callCollectFieldsets($resolver, $parent);

        $codes = array_map(static fn (array $f): string => $f['code'], $result[0]['fields']);
        $this->assertSame(['news_from_date', 'news_to_date'], $codes);
    }

    public function testContainerWithNoFieldGrandchildrenIsNotUnwrappedAsAttribute(): void
    {
        // A `container_*` that wraps only buttons / sub-containers (no Field)
        // must fall through to the normal primitive path so behaviour for
        // non-EAV containers is preserved.
        $resolver = $this->makeResolver();

        $button = $this->makeContainer('advanced_pricing_button', []);
        $container = $this->makeContainer('container_buttons', [$button]);
        $fieldset = $this->makeFieldset('product-details', 'Product Details', [$container]);
        $parent = $this->makeFieldset('product_form', 'Product Form', [$fieldset]);

        $result = $this->callCollectFieldsets($resolver, $parent);

        $this->assertSame([], $result[0]['fields']);
        $this->assertCount(1, $result[0]['children']);
        $this->assertSame('container', $result[0]['children'][0]['type']);
    }

    public function testNonFieldGrandchildInsideAttributeContainerDegradesToStub(): void
    {
        // The product form's `container_price` carries both the price Field
        // and an `advanced_pricing_button` Container. The Field must be
        // surfaced as a real field; the button degrades to a stub so the
        // form keeps loading and the children sequence stays intact.
        $resolver = $this->makeResolver();

        $price = $this->makeField('price', ['formElement' => 'input', 'dataType' => 'price', 'componentType' => 'field']);
        $button = $this->makeContainer('advanced_pricing_button', []);
        $container = $this->makeContainer('container_price', [$price, $button]);
        $fieldset = $this->makeFieldset('product-details', 'Product Details', [$container]);
        $parent = $this->makeFieldset('product_form', 'Product Form', [$fieldset]);

        $result = $this->callCollectFieldsets($resolver, $parent);

        $this->assertCount(2, $result[0]['fields']);
        $this->assertSame('price', $result[0]['fields'][0]['code']);
        $this->assertSame('input', $result[0]['fields'][0]['formElement']);
        $this->assertSame('advanced_pricing_button', $result[0]['fields'][1]['code']);
        $this->assertSame('stub', $result[0]['fields'][1]['formElement']);
    }

    public function testCustomerFormDirectFieldsPathStillWorks(): void
    {
        // Regression: customer_form (and any non-product EAV form whose data
        // provider injects fields directly under the fieldset without a
        // `container_<code>` wrapper) must continue to work — fields land via
        // the existing instanceof Field path, not via the unwrap.
        $resolver = $this->makeResolver();

        $firstname = $this->makeField('firstname', ['formElement' => 'input', 'dataType' => 'text', 'componentType' => 'field']);
        $lastname = $this->makeField('lastname', ['formElement' => 'input', 'dataType' => 'text', 'componentType' => 'field']);
        $fieldset = $this->makeFieldset('customer', 'Customer', [$firstname, $lastname]);
        $parent = $this->makeFieldset('customer_form', 'Customer Form', [$fieldset]);

        $result = $this->callCollectFieldsets($resolver, $parent);

        $codes = array_map(static fn (array $f): string => $f['code'], $result[0]['fields']);
        $this->assertSame(['firstname', 'lastname'], $codes);
    }

    public function testEmptyAttributeContainerDoesNotEmitField(): void
    {
        $resolver = $this->makeResolver();

        $container = $this->makeContainer('container_empty', []);
        $fieldset = $this->makeFieldset('product-details', 'Product Details', [$container]);
        $parent = $this->makeFieldset('product_form', 'Product Form', [$fieldset]);

        $result = $this->callCollectFieldsets($resolver, $parent);

        $this->assertSame([], $result[0]['fields']);
        // No grandchildren -> not an attribute container -> falls through to
        // the primitive path. With no raw config / no structural cues the
        // primitive discriminator can't classify the node, so it's silently
        // dropped (consistent with how the resolver handles unknown
        // child components today — one bad node must not break the form).
        $this->assertSame([], $result[0]['children']);
    }

    /**
     * Instantiate the resolver bypassing its full constructor — only the
     * private methods under test (collectFieldsets, isAttributeContainer,
     * unwrapAttributeContainer, extractFieldConfig) need to run. None of
     * those use the injected services for the assertions we make here.
     */
    private function makeResolver(): ComponentResolver
    {
        $reflection = new ReflectionClass(ComponentResolver::class);
        return $reflection->newInstanceWithoutConstructor();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function callCollectFieldsets(ComponentResolver $resolver, Fieldset $parent): array
    {
        $method = new ReflectionMethod(ComponentResolver::class, 'collectFieldsets');
        $method->setAccessible(true);
        $result = $method->invoke($resolver, $parent, []);
        return is_array($result) ? $result : [];
    }

    /**
     * @param list<object> $children
     */
    private function makeFieldset(string $name, string $label, array $children): Fieldset
    {
        $mock = $this->createMock(Fieldset::class);
        $mock->method('getName')->willReturn($name);
        $mock->method('getData')->willReturnMap([
            ['config', null, ['label' => $label, 'visible' => true, 'collapsible' => false]],
        ]);
        $mock->method('getChildComponents')->willReturn($children);
        return $mock;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function makeField(string $name, array $config): Field
    {
        $mock = $this->createMock(Field::class);
        $mock->method('getName')->willReturn($name);
        $mock->method('getData')->willReturnCallback(static function ($key) use ($config) {
            return $key === 'config' ? $config : null;
        });
        $mock->method('getChildComponents')->willReturn([]);
        return $mock;
    }

    /**
     * @param list<object> $children
     */
    private function makeContainer(string $name, array $children): UiContainer
    {
        $mock = $this->createMock(UiContainer::class);
        $mock->method('getName')->willReturn($name);
        $mock->method('getData')->willReturnCallback(static function ($key) {
            return $key === 'config' ? [] : null;
        });
        $mock->method('getChildComponents')->willReturn($children);
        return $mock;
    }
}
