<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Product;

use Hyva\AdminCompatibility\Model\Form\FieldExtensions;
use Hyva\AdminCompatibility\Model\Form\UiDateFormat;
use Hyva\AdminCompatibility\Model\Product\FormFields;
use Hyva\AdminCompatibility\Model\Product\Translator\FixedProductTax;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Cms\Model\Wysiwyg\Config as WysiwygConfig;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\Manager;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Form\Field;
use PHPUnit\Framework\TestCase;

/**
 * A date field another module adds to the product form and keeps outside the product's attributes.
 */
class ProviderDateFieldTest extends TestCase
{
    private const DATE = 'Magento_Ui/js/form/element/date';

    public function testReadsMagentosPostedFormatAndAlwaysPostsInIt(): void
    {
        // Magento's date element posted "12/24/2026" (en_US M/d/yy), and the module stored it as posted.
        [$fields] = $this->fields();

        $translated = $this->translate($fields, ['vendor_date' => '12/24/2026'], ['dateFormat' => 'M/d/yy']);

        self::assertSame('2026-12-24', $translated['value']);
        self::assertSame('M/DD/YYYY', $translated['postDateFormat']);
        self::assertFalse($translated['omitUntouched']);
    }

    public function testKeepsAnAttributeDateAsTheEditorPostsIt(): void
    {
        [$fields] = $this->fields();

        $translated = $this->translate($fields, ['vendor_date' => '2026-12-24 00:00:00'], [], true);

        self::assertSame('2026-12-24', $translated['value']);
        self::assertArrayNotHasKey('postDateFormat', $translated);
        self::assertTrue($translated['omitUntouched']);
    }

    public function testNamesTheFieldWhoseValueItCannotRead(): void
    {
        [$fields, $diagnostics] = $this->fields(true);
        $diagnostics->expects(self::once())->method('record')->with('form-field-unsupported', [
            'component' => 'product_form', 'field' => 'vendor_date', 'control' => self::DATE,
            'fieldType' => 'date', 'detail' => 'date-value',
        ]);

        self::assertNull($this->translate($fields, ['vendor_date' => '24.12.2026'], ['dateFormat' => 'M/d/yy']));
    }

    public function testConvertsBetweenTheElementsFormatAndIso(): void
    {
        self::assertSame('MM/DD/YYYY', UiDateFormat::posted([]));
        self::assertSame('DD/MM/YYYY', UiDateFormat::posted(['options' => ['dateFormat' => 'dd/MM/y']]));
        self::assertSame('YYYY-MM-DD', UiDateFormat::posted([
            'options' => ['dateFormat' => 'dd/MM/y', 'pickerDateTimeFormat' => 'yyyy-MM-dd'],
        ]));
        self::assertNull(UiDateFormat::posted(['options' => ['dateFormat' => 'd MMM y']]));
        self::assertNull(UiDateFormat::posted(['options' => ['dateFormat' => 'EEE, M/d/yy']]));
        self::assertSame('2026-01-05', UiDateFormat::toIso('1/05/2026', 'M/DD/YYYY'));
        self::assertNull(UiDateFormat::toIso('2/30/2026', 'M/DD/YYYY'));
        self::assertNull(UiDateFormat::toIso('2026-01-05', 'M/DD/YYYY'));
        self::assertSame('1/05/2026', UiDateFormat::fromIso('2026-01-05', 'M/DD/YYYY'));
        self::assertSame('05.01.2026', UiDateFormat::fromIso('2026-01-05', 'DD.MM.YYYY'));
    }

    private function translate(FormFields $fields, array $record, array $options, bool $attribute = false): ?array
    {
        $field = $this->createStub(Field::class);
        $field->method('getName')->willReturn('vendor_date');
        $field->method('getChildComponents')->willReturn([]);
        $group = $this->createStub(UiComponentInterface::class);
        $group->method('getChildComponents')->willReturn(['vendor_date' => $field]);
        $resource = $this->createStub(ProductResource::class);
        $resource->method('getAttribute')->willReturn($attribute);
        $product = $this->createStub(Product::class);
        $product->method('getResource')->willReturn($resource);
        $product->method('getId')->willReturn(214);
        $this->configuration = [
            'formElement' => 'date', 'component' => self::DATE, 'dataScope' => 'vendor_date', 'options' => $options,
        ];

        $translated = (new \ReflectionMethod($fields, 'fields'))
            ->invoke($fields, $group, 'vendor', $record, false, $product);
        return $translated === null ? null : $translated[0];
    }

    /**
     * @var array The UI component config the stubbed field extensions return for the field.
     */
    private array $configuration = [];

    private function fields(bool $expectReport = false): array
    {
        $extensions = $this->createStub(FieldExtensions::class);
        $extensions->method('configuration')->willReturnCallback(fn (): array => $this->configuration);
        $extensions->method('prepareField')->willReturnArgument(0);
        $extensions->method('validation')->willReturn([]);
        $diagnostics = $expectReport
            ? $this->createMock(FallbackDiagnostics::class)
            : $this->createStub(FallbackDiagnostics::class);

        return [new FormFields(
            $this->createStub(ScopeConfigInterface::class),
            $this->createStub(Manager::class),
            $this->createStub(WysiwygConfig::class),
            $this->createStub(FixedProductTax::class),
            $diagnostics,
            $extensions
        ), $diagnostics];
    }
}
