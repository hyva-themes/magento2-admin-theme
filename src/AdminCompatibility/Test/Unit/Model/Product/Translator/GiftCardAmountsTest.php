<?php

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Product\Translator;

use Hyva\AdminCompatibility\Model\Product\Translator\GiftCardAmounts;
use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Framework\View\Element\UiComponentInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GiftCardAmountsTest extends TestCase
{
    private const SAVED = ['value_id' => '1', 'website_id' => '0', 'value' => '10.00', 'attribute_id' => '134',
        'row_id' => '214', 'website_value' => 10];

    public function testKeepsTheValuesMagentoPostsWithALoadedRow(): void
    {
        $field = (new GiftCardAmounts())->translate($this->amounts(), ['giftcard_amounts' => [self::SAVED]], $this->product(), false);

        self::assertSame('rows', $field['type']);
        self::assertSame('product[giftcard_amounts]', $field['name']);
        self::assertFalse($field['showWebsite']);
        self::assertSame(['0' => 'All Websites [USD]'], $field['websites']);
        self::assertSame([[
            'value' => '10.00', 'website_id' => '0',
            'saved' => ['value_id' => '1', 'attribute_id' => '134', 'row_id' => '214', 'website_value' => '10'],
        ]], $field['value']);
    }

    #[DataProvider('unsupported')]
    public function testLeavesOtherShapesToMagento(array $override, array $rows, string $backend): void
    {
        $node = $this->amounts($override);
        self::assertNull((new GiftCardAmounts())->translate($node, ['giftcard_amounts' => $rows], $this->product($backend), false));
    }

    public static function unsupported(): array
    {
        $backend = 'Magento\GiftCard\Model\Attribute\Backend\Giftcard\Amount';
        return [
            'another backend' => [[], [], 'Vendor\Module\Backend'],
            'sortable rows' => [['dndConfig' => ['enabled' => true]], [], $backend],
            'another amount rule' => [['amount' => ['validation' => ['validate-digits' => true]]], [], $backend],
            'hidden website with a choice' => [['websites' => [['value' => '0', 'label' => 'All'], ['value' => '1', 'label' => 'Main']]], [], $backend],
            'row with unknown data' => [[], [self::SAVED + ['price' => '10']], $backend],
            'partly saved row' => [[], [['value' => '10', 'website_id' => '0', 'value_id' => '3']], $backend],
        ];
    }

    public function testRestoresEditedNewAndRemovedRows(): void
    {
        $translator = new GiftCardAmounts();
        $field = $translator->translate($this->amounts(), ['giftcard_amounts' => [
            self::SAVED, ['value_id' => '2', 'website_value' => 25, 'value' => '25.00'] + self::SAVED,
        ]], $this->product(), false);
        $posted = [
            'product[giftcard_amounts][1][value_id]' => '2', 'product[giftcard_amounts][1][website_id]' => '0',
            'product[giftcard_amounts][1][value]' => '30', 'product[giftcard_amounts][1][attribute_id]' => '134',
            'product[giftcard_amounts][1][row_id]' => '214', 'product[giftcard_amounts][1][website_value]' => '25',
            'product[giftcard_amounts][1][initialize]' => 'true',
            'product[giftcard_amounts][2][value]' => '50', 'product[giftcard_amounts][2][website_id]' => '0',
            'product[name]' => 'Card',
        ];

        self::assertTrue($translator->restoreRows($posted, $field));
        self::assertSame(['product[name]' => 'Card'], $posted);
        self::assertSame(['30', '50'], array_column($field['value'], 'value'));
        self::assertSame([], $field['value'][1]['saved']);
    }

    public function testRejectsARowClaimingAnotherSavedAmount(): void
    {
        $translator = new GiftCardAmounts();
        $field = $translator->translate($this->amounts(), ['giftcard_amounts' => [self::SAVED]], $this->product(), false);
        $posted = [
            'product[giftcard_amounts][0][value_id]' => '1', 'product[giftcard_amounts][0][website_id]' => '0',
            'product[giftcard_amounts][0][value]' => '10', 'product[giftcard_amounts][0][attribute_id]' => '134',
            'product[giftcard_amounts][0][row_id]' => '999', 'product[giftcard_amounts][0][website_value]' => '10',
            'product[giftcard_amounts][0][initialize]' => 'true',
        ];

        self::assertFalse($translator->restoreRows($posted, $field));
    }

    private function product(string $backend = 'Magento\GiftCard\Model\Attribute\Backend\Giftcard\Amount'): Product
    {
        $attribute = $this->createStub(AbstractAttribute::class);
        $attribute->method('getBackendModel')->willReturn($backend);
        $product = $this->createStub(Product::class);
        $product->method('getAttributes')->willReturn(['giftcard_amounts' => $attribute]);
        $product->method('isLockedAttribute')->willReturn(false);
        return $product;
    }

    private function amounts(array $override = []): UiComponentInterface
    {
        $amount = $this->node('value', array_replace([
            'dataScope' => 'value', 'formElement' => 'input', 'component' => 'Magento_Ui/js/form/element/abstract',
            'addbefore' => '$', 'label' => 'Amount',
            'validation' => ['validate-greater-than-zero' => true, 'required-entry' => true, 'validate-number' => true],
        ], $override['amount'] ?? []));
        $website = $this->node('website_id', [
            'dataScope' => 'website_id', 'formElement' => 'select', 'component' => 'Magento_Ui/js/form/element/select',
            'visible' => false, 'options' => $override['websites'] ?? [['value' => '0', 'label' => 'All Websites [USD]']],
        ]);
        $delete = $this->node('actionDelete', ['component' => 'Magento_Ui/js/dynamic-rows/action-delete', 'dataScope' => 'delete']);
        $record = $this->node('record', ['component' => 'Magento_Ui/js/lib/core/collection', 'dataScope' => ''], [
            'value' => $amount, 'website_id' => $website, 'actionDelete' => $delete,
        ]);
        unset($override['amount'], $override['websites']);

        return $this->node('giftcard_amounts', array_replace([
            'component' => 'Magento_Ui/js/dynamic-rows/dynamic-rows', 'componentType' => 'dynamicRows',
            'itemTemplate' => 'record', 'renderDefaultRecord' => false, 'dataScope' => '', 'dndConfig' => ['enabled' => false],
            'label' => 'Amount', 'addButtonLabel' => 'Add Amount',
        ], $override), ['record' => $record]);
    }

    private function node(string $name, array $config, array $children = []): UiComponentInterface
    {
        $node = $this->createStub(UiComponentInterface::class);
        $node->method('getName')->willReturn($name);
        $node->method('getChildComponents')->willReturn($children);
        $node->method('getComponent')->willReturnCallback(static fn (string $child) => $children[$child] ?? null);
        $node->method('getData')->willReturnCallback(static function (string $key = '') use ($config) {
            return $key === 'config' ? $config : ($key === 'config/dataScope' ? ($config['dataScope'] ?? null) : null);
        });
        return $node;
    }
}
