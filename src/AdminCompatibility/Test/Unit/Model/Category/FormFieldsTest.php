<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Category;

use Hyva\AdminCompatibility\Model\Category\Description;
use Hyva\AdminCompatibility\Model\Category\DesignFields;
use Hyva\AdminCompatibility\Model\Category\FormFields;
use Hyva\AdminCompatibility\Model\Category\InheritedSettings;
use Hyva\AdminCompatibility\Model\Form\FieldExtensions;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Catalog\Model\Category;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Container;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class FormFieldsTest extends TestCase
{
    private const MODES = [
        ['value' => 'PRODUCTS', 'label' => 'Products only'],
        ['value' => 'PAGE', 'label' => 'Static block only'],
    ];

    public function testSelectWithoutCaptionTakesItsFirstOptionForAMissingValueAsMagentoPostsIt(): void
    {
        $field = $this->field(['formElement' => 'select', 'options' => self::MODES], []);

        $this->assertSame('PRODUCTS', $field['value']);
        $this->assertSame(['PRODUCTS', 'PAGE'], array_column($field['options'], 'value'));
    }

    public function testSelectKeepsAStoredValue(): void
    {
        $field = $this->field(['formElement' => 'select', 'options' => self::MODES], ['display_mode' => 'PAGE']);

        $this->assertSame('PAGE', $field['value']);
    }

    public function testSelectWithACaptionStaysEmpty(): void
    {
        $field = $this->field(['formElement' => 'select', 'options' => self::MODES, 'caption' => 'Choose'], []);

        $this->assertSame('', $field['value']);
        $this->assertSame(['', 'PRODUCTS', 'PAGE'], array_column($field['options'], 'value'));
        $this->assertSame('Choose', $field['options'][0]['label']);
    }

    public function testSelectWithAnEmptyOptionStaysEmpty(): void
    {
        $options = [['value' => '', 'label' => 'None'], ...self::MODES];
        $field = $this->field(['formElement' => 'select', 'options' => $options], []);

        $this->assertSame('', $field['value']);
        $this->assertSame(['', 'PRODUCTS', 'PAGE'], array_column($field['options'], 'value'));
    }

    public function testAListedModuleSectionIsLinkedWhileTheRestOfThePageStaysNative(): void
    {
        $diagnostics = $this->createMock(FallbackDiagnostics::class);
        $diagnostics->expects($this->never())->method('record');

        $prepared = $this->formFields($diagnostics, ['category_permissions'], ['category_permissions' => 'Who can browse'])
            ->prepare($this->categoryForm(), [], $this->category());

        $this->assertSame(['general'], array_column($prepared['groups'], 'id'));
        $this->assertSame(
            [['id' => 'category_permissions', 'label' => 'Category Permissions', 'note' => 'Who can browse']],
            $prepared['legacySections']
        );
        $this->assertArrayNotHasKey('permissions', $prepared['names']);
    }

    public function testAnUnlistedModuleSectionWithItsOwnControlKeepsThePageFallback(): void
    {
        $diagnostics = $this->createMock(FallbackDiagnostics::class);
        $diagnostics->expects($this->once())->method('record')->with('form-field-unsupported', $this->callback(
            static fn (array $context): bool => $context['field'] === 'category_permissions_container'
        ));

        $this->assertNull($this->formFields($diagnostics)->prepare($this->categoryForm(), [], $this->category()));
    }

    /**
     * Magento's category form with General (one text field) and Adobe Commerce's Category Permissions fieldset,
     * whose rows are a dynamic-rows control inside a container.
     */
    private function categoryForm(): UiComponentInterface
    {
        $name = $this->component(Field::class, [
            'formElement' => 'input', 'dataScope' => 'name', 'label' => 'Category Name', 'sortOrder' => 10,
            'component' => 'Magento_Ui/js/form/element/abstract',
        ]);
        $general = $this->component(Fieldset::class, ['label' => '', 'sortOrder' => 5], ['name' => $name]);
        $rows = $this->component(Container::class, ['component' => 'uiComponent']);
        $permissions = $this->component(
            Fieldset::class,
            ['label' => 'Category Permissions', 'collapsible' => true, 'sortOrder' => 50],
            ['category_permissions_container' => $rows]
        );

        return $this->component(UiComponentInterface::class, [], [
            'general' => $general, 'category_permissions' => $permissions,
        ]);
    }

    /**
     * @param class-string $class
     * @param array<string, mixed> $config
     * @param array<string, UiComponentInterface> $children
     */
    private function component(string $class, array $config, array $children = []): UiComponentInterface
    {
        $component = $this->createMock($class);
        $component->method('getData')->willReturnCallback(static fn (string $key = '') => match (true) {
            $key === 'config' => $config,
            str_starts_with($key, 'config/') => $config[substr($key, 7)] ?? null,
            default => null,
        });
        $component->method('getChildComponents')->willReturn($children);

        return $component;
    }

    /**
     * @param string[] $legacyGroups
     * @param array<string, string> $legacyNotes
     */
    private function formFields(
        FallbackDiagnostics $diagnostics,
        array $legacyGroups = [],
        array $legacyNotes = []
    ): FormFields
    {
        $extensions = $this->createMock(FieldExtensions::class);
        $extensions->method('configuration')->willReturnCallback(
            static fn (UiComponentInterface $child): array => (array) $child->getData('config')
        );
        $extensions->method('prepareField')->willReturnArgument(0);
        $extensions->method('validation')->willReturn([]);

        return new FormFields(
            $this->createMock(DesignFields::class),
            $this->createMock(Description::class),
            $diagnostics,
            $extensions,
            $this->createMock(InheritedSettings::class),
            $legacyGroups,
            [],
            $legacyNotes
        );
    }

    private function category(): Category
    {
        $category = $this->createMock(Category::class);
        $category->method('isLockedAttribute')->willReturn(false);
        $category->method('getStoreId')->willReturn(0);

        return $category;
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $record
     * @return array<string, mixed>
     */
    private function field(array $config, array $record): array
    {
        $extensions = $this->createMock(FieldExtensions::class);
        $extensions->method('prepareField')->willReturnArgument(0);
        $extensions->method('validation')->willReturn([]);
        $fields = new FormFields(
            $this->createMock(DesignFields::class),
            $this->createMock(Description::class),
            $this->createMock(FallbackDiagnostics::class),
            $extensions,
            $this->createMock(InheritedSettings::class)
        );
        $category = $this->createMock(Category::class);
        $category->method('isLockedAttribute')->willReturn(false);
        $category->method('getStoreId')->willReturn(0);
        $method = new \ReflectionMethod($fields, 'field');
        $method->setAccessible(true);
        $field = $method->invoke(
            $fields,
            $config + ['component' => 'Magento_Ui/js/form/element/select', 'label' => 'Display mode'],
            'display_mode',
            $record,
            $category
        );
        $this->assertIsArray($field);

        return $field;
    }
}
