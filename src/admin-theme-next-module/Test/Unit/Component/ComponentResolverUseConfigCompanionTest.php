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
 * Pure-transform tests for the "Use Config Settings" switcher pairing pattern.
 *
 * The pattern surfaces on the product form's Gift Options tab
 * (`gift_message_available` + `use_config_gift_message_available`) and on
 * Adobe Commerce installs' gift-wrapping companion fields, plus several other
 * `use_config_*` siblings vendor emits via EAV modifiers
 * (e.g. tax_class_id, manage_stock under `quantity_and_stock_status`).
 *
 * The resolver detects the `use_config_<X>` sibling inside an EAV
 * `container_<X>` wrapper and folds its config into the primary `<X>`
 * field's `use_config_companion` metadata. The companion itself also
 * surfaces as a sibling field entry with `formElement: 'state'` so
 * FormRenderer's hydration walker still hydrates `formState[use_config_<X>]`
 * — but resolveFieldTemplate silent-degrades that entry (the companion's
 * checkbox + hidden POST inputs render inline via
 * FormRenderer::renderUseConfigCompanion(), which the primary field
 * template invokes).
 *
 * Tests use reflection to call private resolver methods directly, bypassing
 * Magento DI. Mocked components stand in for the live UI component tree.
 */
class ComponentResolverUseConfigCompanionTest extends TestCase
{
    public function testCompanionFieldIsFoldedIntoPrimaryUseConfigMetadata(): void
    {
        $resolver = $this->makeResolver();

        $primary = $this->makeField('gift_message_available', [
            'label'         => 'Allow Gift Message',
            'formElement'   => 'select',
            'dataType'      => 'text',
            'componentType' => 'field',
            'options'       => [
                ['value' => '1', 'label' => 'Yes'],
                ['value' => '0', 'label' => 'No'],
                ['value' => '2', 'label' => 'Use config'],
            ],
        ]);
        $companion = $this->makeField('use_config_gift_message_available', [
            'label'         => '',
            'formElement'   => 'checkbox',
            'dataType'      => 'number',
            'componentType' => 'field',
            'description'   => 'Use Config Settings',
            'dataScope'     => 'use_config_gift_message_available',
        ]);
        $container = $this->makeContainer('container_gift_message_available', [$primary, $companion]);
        $fieldset = $this->makeFieldset('gift-options', 'Gift Options', [$container]);
        $parent = $this->makeFieldset('product_form', 'Product Form', [$fieldset]);

        $result = $this->callCollectFieldsets($resolver, $parent);

        $this->assertCount(1, $result, 'one resolved fieldset expected');
        $this->assertSame('gift-options', $result[0]['name']);

        // Two field entries — primary (with companion metadata) and
        // companion-as-state (so hydration walker sees it).
        $this->assertCount(2, $result[0]['fields']);

        $primaryEntry = $result[0]['fields'][0];
        $this->assertSame('gift_message_available', $primaryEntry['code']);
        $this->assertSame('select', $primaryEntry['formElement']);
        $this->assertArrayHasKey('use_config_companion', $primaryEntry);
        $this->assertSame(
            'use_config_gift_message_available',
            $primaryEntry['use_config_companion']['code']
        );
        $this->assertSame(
            'use_config_gift_message_available',
            $primaryEntry['use_config_companion']['dataScope']
        );
    }

    public function testCompanionIsEmittedAsStateOnlySiblingAfterPrimary(): void
    {
        // The companion sibling needs to survive into the field list so
        // FormRenderer::getFormInitialState() hydrates `formState[use_config_<X>]`
        // — but with `formElement: 'state'` so the field-template resolver
        // silent-degrades it (no duplicate POST input row).
        $resolver = $this->makeResolver();

        $primary = $this->makeField('gift_message_available', [
            'formElement'   => 'select',
            'dataType'      => 'text',
            'componentType' => 'field',
        ]);
        $companion = $this->makeField('use_config_gift_message_available', [
            'formElement'   => 'checkbox',
            'componentType' => 'field',
        ]);
        $container = $this->makeContainer('container_gift_message_available', [$primary, $companion]);
        $fieldset = $this->makeFieldset('gift-options', 'Gift Options', [$container]);
        $parent = $this->makeFieldset('product_form', 'Product Form', [$fieldset]);

        $result = $this->callCollectFieldsets($resolver, $parent);

        $companionEntry = $result[0]['fields'][1];
        $this->assertSame('use_config_gift_message_available', $companionEntry['code']);
        $this->assertSame('state', $companionEntry['formElement']);
        $this->assertSame('gift_message_available', $companionEntry['use_config_companion_of']);
        $this->assertFalse($companionEntry['visible']);
    }

    public function testFieldsWithoutCompanionRetainTheirOriginalShape(): void
    {
        // Regression: a non-paired field in an unrelated container must NOT
        // pick up a `use_config_companion` key, and its formElement must
        // not be rewritten to `state`.
        $resolver = $this->makeResolver();

        $field = $this->makeField('name', [
            'formElement'   => 'input',
            'dataType'      => 'text',
            'componentType' => 'field',
        ]);
        $container = $this->makeContainer('container_name', [$field]);
        $fieldset = $this->makeFieldset('product-details', 'Product Details', [$container]);
        $parent = $this->makeFieldset('product_form', 'Product Form', [$fieldset]);

        $result = $this->callCollectFieldsets($resolver, $parent);

        $entry = $result[0]['fields'][0];
        $this->assertSame('name', $entry['code']);
        $this->assertSame('input', $entry['formElement']);
        $this->assertArrayNotHasKey('use_config_companion', $entry);
    }

    public function testCompanionWithoutMatchingPrimaryFallsThroughAsRegularField(): void
    {
        // Defensive: a `use_config_<X>` field that lands without its sibling
        // primary (atypical, but no reason to crash) must surface as a
        // normal field entry rather than being silently dropped.
        $resolver = $this->makeResolver();

        $orphan = $this->makeField('use_config_orphan', [
            'formElement'   => 'checkbox',
            'componentType' => 'field',
        ]);
        $container = $this->makeContainer('container_orphan_use_config', [$orphan]);
        $fieldset = $this->makeFieldset('product-details', 'Product Details', [$container]);
        $parent = $this->makeFieldset('product_form', 'Product Form', [$fieldset]);

        $result = $this->callCollectFieldsets($resolver, $parent);

        $this->assertCount(1, $result[0]['fields']);
        $entry = $result[0]['fields'][0];
        $this->assertSame('use_config_orphan', $entry['code']);
        // No companion pairing happened — surface as the original checkbox.
        $this->assertSame('checkbox', $entry['formElement']);
        $this->assertArrayNotHasKey('use_config_companion_of', $entry);
    }

    /**
     * Instantiate the resolver bypassing its full constructor.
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
