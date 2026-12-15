<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Product;

use Hyva\AdminCompatibility\Model\Product\CollectionTranslator;
use Hyva\AdminCompatibility\Model\Product\LinkedProductDetails;
use Hyva\AdminCompatibility\Model\Product\Translator\DownloadableLinksFactory;
use Magento\Catalog\Model\Product;
use Magento\Framework\Locale\FormatInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class CustomOptionPricesTest extends TestCase
{
    public function testOptionAndValuePricesWearTheCurrencyMagentoPutsBeforeThem(): void
    {
        $collection = $this->translate('€')['data']['collections'][0];
        $fields = array_column($collection['fields'], null, 'path');

        self::assertSame('€', $fields['price']['prefix']);
        self::assertArrayNotHasKey('prefix', $fields['title']);
        $values = array_column($fields['values']['collection']['fields'], null, 'path');
        self::assertSame('€', $values['price']['prefix']);

        $collection = $this->translate(null)['data']['collections'][0];
        $fields = array_column($collection['fields'], null, 'path');

        self::assertArrayNotHasKey('prefix', $fields['price']);
    }

    public function testWhatIsPostedIsUnchanged(): void
    {
        $section = $this->translate('€', [['title' => 'Engraving', 'type' => 'field', 'price' => '5', 'sort_order' => 1]]);

        self::assertSame([
            'product[affect_product_custom_options]' => 1,
            'product[options][0][title]' => 'Engraving',
            'product[options][0][type]' => 'field',
            'product[options][0][price]' => '5',
            'product[options][0][sort_order]' => '1',
        ], $section['data']['preserved']);
    }

    private function translate(?string $currency, array $rows = []): array
    {
        $price = $this->node('price', ['formElement' => 'input', 'dataScope' => 'price', 'dataType' => 'price']
            + ($currency === null ? [] : ['addbefore' => $currency]));
        $valueRecord = $this->node('record', ['componentType' => 'container'], [
            'title' => $this->node('title', ['formElement' => 'input', 'dataScope' => 'title']),
            'price' => $price,
        ]);
        $values = $this->node('values', ['componentType' => 'dynamicRows', 'dataScope' => 'values'], [
            'record' => $valueRecord,
        ]);
        $record = $this->node('record', ['componentType' => 'container'], [
            'title' => $this->node('title', ['formElement' => 'input', 'dataScope' => 'title']),
            'price' => $price,
            'values' => $values,
        ]);
        $options = $this->node('options', ['componentType' => 'dynamicRows'], ['record' => $record]);
        $context = $this->createMock(ContextInterface::class);
        $context->method('getUrl')->willReturn('https://example.test/mui');
        $section = $this->node('custom_options', [], ['options' => $options]);
        $section->method('getContext')->willReturn($context);
        $section->method('getComponent')->willReturn(null);
        $product = $this->getMockBuilder(Product::class)->disableOriginalConstructor()
            ->onlyMethods(['getTypeId', 'getId', 'getStoreId', '__call'])->getMock();
        // getOptionsReadonly() is a magic getter.
        $product->method('__call')->willReturn(false);
        $product->method('getTypeId')->willReturn('simple');
        $product->method('getId')->willReturn(1);
        $product->method('getStoreId')->willReturn(0);

        $translator = new CollectionTranslator(
            $this->createMock(DownloadableLinksFactory::class),
            $this->createMock(LinkedProductDetails::class),
            $this->createMock(FormatInterface::class)
        );
        return $translator->translate($section, ['product' => ['options' => $rows]], $product);
    }

    private function node(string $name, array $config, array $children = []): UiComponentInterface
    {
        $node = $this->createMock(UiComponentInterface::class);
        $node->method('getName')->willReturn($name);
        $node->method('getData')->willReturnCallback(static fn ($key = '') => $key === 'config' ? $config : null);
        $node->method('getChildComponents')->willReturn($children);
        return $node;
    }
}
