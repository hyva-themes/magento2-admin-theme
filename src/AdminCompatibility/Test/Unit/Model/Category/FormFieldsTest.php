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
