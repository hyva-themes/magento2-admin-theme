<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Product;

use Hyva\AdminCompatibility\Model\Form\FieldExtensions;
use Hyva\AdminCompatibility\Model\Product\FormFields;
use Hyva\AdminCompatibility\Model\Product\Translator\FixedProductTax;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Cms\Model\Wysiwyg\Config as WysiwygConfig;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\Manager;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Form\Field;
use PHPUnit\Framework\TestCase;

class UseConfigPairTest extends TestCase
{
    private const RMA_FLAG = 'Magento_Rma/js/components/use-config-settings/single-checkbox';

    public function testRecognisesMagentosStockUseConfigPair(): void
    {
        [$group, $extensions] = $this->pair('gift_message_available', [
            'component' => 'Magento_Ui/js/form/element/single-checkbox-use-config',
        ], [
            'exports' => ['checked' => '${$.parentName}.gift_message_available:isUseConfig'],
        ]);

        $pair = $this->invoke($this->fields($extensions), 'useConfigPair', $group, ['component' => '']);

        self::assertSame('gift_message_available', $pair[0]->getName());
    }

    public function testRecognisesAFlagComponentRegisteredWithTheValueItDisables(): void
    {
        [$group, $extensions] = $this->pair('is_returnable', [
            'component' => 'Magento_Ui/js/form/element/single-checkbox',
            'imports' => ['disabled' => '${$.parentName}.use_config_is_returnable:disableIsReturnable'],
        ], ['component' => self::RMA_FLAG]);

        $registered = $this->fields($extensions, [self::RMA_FLAG => ['disables' => 'disableIsReturnable']]);
        self::assertNotNull($this->invoke($registered, 'useConfigPair', $group, ['component' => '']));
        self::assertNull($this->invoke($this->fields($extensions), 'useConfigPair', $group, ['component' => '']));
    }

    public function testRejectsAPairWhoseFlagIsNotBinary(): void
    {
        [$group, $extensions] = $this->pair('gift_message_available', [
            'component' => 'Magento_Ui/js/form/element/single-checkbox-use-config',
        ], [
            'exports' => ['checked' => '${$.parentName}.gift_message_available:isUseConfig'],
            'valueMap' => ['true' => 'yes', 'false' => 'no'],
        ]);

        self::assertNull($this->invoke($this->fields($extensions), 'useConfigPair', $group, ['component' => '']));
    }

    public function testStoreViewPairStartsFromMagentosInheritanceAndFlag(): void
    {
        [$group, $extensions] = $this->pair('is_returnable', [
            'component' => 'Magento_Ui/js/form/element/single-checkbox',
            'imports' => ['disabled' => '${$.parentName}.use_config_is_returnable:disableIsReturnable'],
            'disabled' => true,
            'service' => ['template' => 'ui/form/element/helper/service'],
        ], ['component' => self::RMA_FLAG]);
        $extensions->method('prepareField')->willReturnArgument(0);
        $extensions->method('validation')->willReturn([]);
        $fields = $this->fields($extensions, [self::RMA_FLAG => ['disables' => 'disableIsReturnable']]);

        $pair = $fields->scopedUseConfigField($group, ['is_returnable' => '1', 'use_config_is_returnable' => '1']);

        self::assertSame('is_returnable', $pair['code']);
        self::assertTrue($pair['inherited']);
        self::assertSame('2', $pair['field']['value']);
        self::assertSame(['name' => 'product[use_config_is_returnable]', 'value' => '1'], $pair['field']['useConfig']);
        self::assertFalse($pair['field']['disabled']);
    }

    public function testUnsavedProductWithoutAValuePostsNoBesideTheFlag(): void
    {
        // A new product's provider has no Allow Gift Message value; Magento's checkbox then posts 0 with the flag.
        [$group, $extensions] = $this->pair('gift_message_available', [
            'component' => 'Magento_Ui/js/form/element/single-checkbox-use-config', 'formElement' => 'select',
        ], [
            'exports' => ['checked' => '${$.parentName}.gift_message_available:isUseConfig'],
        ]);
        $extensions->method('prepareField')->willReturnArgument(0);
        $extensions->method('validation')->willReturn([]);
        $fields = $this->fields($extensions);
        [$value, $config] = $this->invoke($fields, 'useConfigPair', $group, ['component' => '']);

        $field = $this->invoke($fields, 'useConfigField', $value, $config, [
            'gift_message_available' => null, 'use_config_gift_message_available' => '1',
        ], '');

        self::assertSame('2', $field['value']);
        self::assertSame(['name' => 'product[use_config_gift_message_available]', 'value' => '0'], $field['useConfig']);
    }

    public function testGiftCardPairKeepsItsValueBesideTheFlag(): void
    {
        [$group, $extensions] = $this->pair('lifetime', [
            'component' => 'Magento_Ui/js/form/element/abstract',
            'imports' => ['disabled' => '${$.parentName}.use_config_lifetime:checked', '__disableTmpl' => ['disabled' => false]],
            'formElement' => 'input', 'validation' => ['validate-number' => true],
        ], ['imports' => [], 'component' => 'Magento_Ui/js/form/element/single-checkbox', 'description' => 'Use Config Settings']);
        $extensions->method('prepareField')->willReturnArgument(0);
        $extensions->method('validation')->willReturn([]);
        $fields = $this->fields($extensions);

        $field = $this->invoke($fields, 'checkedPairField', $this->invoke($fields, 'checkedPair', $group, ['component' => '']), [
            'lifetime' => '30', 'use_config_lifetime' => '0',
        ], '');

        self::assertSame('30', $field['value']);
        self::assertSame(['name' => 'product[use_config_lifetime]', 'checked' => false, 'label' => 'Use Config Settings'], $field['configFlag']);
        self::assertFalse($field['omitUntouched']);
        $scoped = $fields->scopedUseConfigField($group, ['lifetime' => '30', 'use_config_lifetime' => '1']);
        self::assertTrue($scoped['standalone']);
        self::assertTrue($scoped['field']['configFlag']['checked']);
    }

    public function testGiftCardSwitchPairUsesTheYesNoConfigChoice(): void
    {
        [$group, $extensions] = $this->pair('allow_message', [
            'component' => 'Magento_Ui/js/form/element/single-checkbox', 'formElement' => 'select',
            'imports' => ['disabled' => '${$.parentName}.use_config_allow_message:checked'],
        ], ['imports' => [], 'component' => 'Magento_Ui/js/form/element/single-checkbox']);
        $extensions->method('prepareField')->willReturnArgument(0);
        $extensions->method('validation')->willReturn([]);
        $fields = $this->fields($extensions);

        $field = $this->invoke($fields, 'checkedPairField', $this->invoke($fields, 'checkedPair', $group, ['component' => '']), [
            'allow_message' => '1', 'use_config_allow_message' => '1',
        ], '');

        self::assertSame('2', $field['value']);
        self::assertSame(['name' => 'product[use_config_allow_message]', 'value' => '1'], $field['useConfig']);
    }

    public function testGiftCardPairNeedsTheFlagToDisableTheValue(): void
    {
        [$group, $extensions] = $this->pair('lifetime', [
            'component' => 'Magento_Ui/js/form/element/abstract', 'formElement' => 'input',
            'imports' => ['disabled' => '${$.parentName}.use_config_lifetime:value'],
        ], ['imports' => [], 'component' => 'Magento_Ui/js/form/element/single-checkbox']);

        self::assertNull($this->invoke($this->fields($extensions), 'checkedPair', $group, ['component' => '']));
    }

    public function testStoreViewTellsAPairItCannotReproduceFromAnOrdinaryGroup(): void
    {
        // A flag of another component than Magento's checkbox may disable the value in ways the editor cannot follow.
        [$group, $extensions] = $this->pair('lifetime', [
            'component' => 'Magento_Ui/js/form/element/abstract',
            'imports' => ['disabled' => '${$.parentName}.use_config_lifetime:checked'],
            'formElement' => 'input',
        ], ['imports' => [], 'component' => 'Vendor_Module/js/flag']);
        $fields = $this->fields($extensions);

        self::assertNull($fields->scopedUseConfigField($group, []));

        $plain = $this->createStub(UiComponentInterface::class);
        $plain->method('getChildComponents')->willReturn([]);
        self::assertFalse($fields->scopedUseConfigField($plain, []));
    }

    public function testMultiselectDropsTheSourcesEmptyOptionWhileASelectKeepsIt(): void
    {
        $extensions = $this->createStub(FieldExtensions::class);
        $extensions->method('prepareField')->willReturnArgument(0);
        $extensions->method('validation')->willReturn([]);
        $fields = $this->fields($extensions);
        $field = $this->createStub(Field::class);
        $field->method('getName')->willReturn('material');
        $options = [['value' => '', 'label' => ' '], ['value' => '0', 'label' => 'None'], ['value' => '12', 'label' => 'Leather']];

        foreach (['multiselect' => ['0', '12'], 'select' => ['', '0', '12']] as $element => $expected) {
            $translated = $this->invoke($fields, 'field', $field, [
                'formElement' => $element, 'dataScope' => 'material', 'options' => $options,
            ], ['material' => '12'], false, '', false);

            self::assertSame($expected, array_column($translated['options'], 'value'), $element);
        }
    }

    public function testSelectWithoutCaptionPostsItsFirstOptionForAMissingValueOnAnExistingProduct(): void
    {
        // Magento's select without a caption shows its first option and the form posts it, new product or not.
        $extensions = $this->createStub(FieldExtensions::class);
        $extensions->method('prepareField')->willReturnArgument(0);
        $extensions->method('validation')->willReturn([]);
        $fields = $this->fields($extensions);
        $field = $this->createStub(Field::class);
        $field->method('getName')->willReturn('vendor_flag');
        $config = ['formElement' => 'select', 'dataScope' => 'vendor_flag',
            'options' => [['value' => 1, 'label' => 'Yes'], ['value' => 0, 'label' => 'No']]];

        $missing = $this->invoke($fields, 'field', $field, $config, ['entity_id' => '7'], false, '', false);
        self::assertSame('1', (string) $missing['value']);
        self::assertFalse($missing['omitUntouched']);
        self::assertSame(['1', '0'], array_map('strval', array_column($missing['options'], 'value')));

        $stored = $this->invoke($fields, 'field', $field, $config, ['vendor_flag' => '0'], false, '', false);
        self::assertSame('0', (string) $stored['value']);

        $captioned = $this->invoke($fields, 'field', $field, $config + ['caption' => 'Choose'], [], false, '', false);
        self::assertSame('', (string) $captioned['value']);
        self::assertTrue($captioned['omitUntouched']);
    }

    public function testSelectsKeepStoredValuesThatTheirSourceNoLongerOffers(): void
    {
        $extensions = $this->createStub(FieldExtensions::class);
        $extensions->method('prepareField')->willReturnArgument(0);
        $extensions->method('validation')->willReturn([]);
        $fields = $this->fields($extensions);
        $field = $this->createStub(Field::class);
        $field->method('getName')->willReturn('material');
        $config = [
            'formElement' => 'select', 'component' => 'Magento_Ui/js/form/element/select',
            'options' => [['value' => '0', 'label' => 'None']],
        ];
        $translate = fn (array $record, array $settings = []) =>
            $this->invoke($fields, 'field', $field, $settings + $config, $record, false, '', false);

        $stored = $translate(['material' => 42]);
        self::assertSame('42', (string) $stored['value']);
        self::assertSame(['0', '42'], array_column($stored['options'], 'value'));
        self::assertSame('Unavailable (42)', $stored['options'][1]['label']);
        self::assertFalse($stored['omitUntouched']);
        self::assertSame($config['options'], $translate(['material' => 0])['options']);
        self::assertSame('0', $translate([])['value']);
        self::assertNull($translate([], ['default' => 42]));
        self::assertNull($translate(['material' => 42], ['options' => [['label' => 'Missing value']]]));

        $multi = ['formElement' => 'multiselect', 'component' => 'Magento_Ui/js/form/element/multiselect'];
        foreach (['0,42,7', ['0', '42', '7']] as $selection) {
            $stored = $translate(['material' => $selection], $multi);
            self::assertSame($selection, $stored['value']);
            self::assertSame(['0', '42', '7'], array_column($stored['options'], 'value'));
        }
        self::assertNull($translate(['material' => [['id' => 42]]], $multi));
        $field->method('getData')->willReturnMap([['config/component', null, 'Vendor_Module/js/custom-picker']]);
        self::assertNull($translate(['material' => 42]));
    }

    public function testCheckboxWithoutAValuePostsItsUncheckedValueAsMagentosCheckboxDoes(): void
    {
        // Adobe Commerce's "Set Product as New" (is_new) has no stored value on a product that is not new; Magento's
        // single checkbox still posts its unchecked value, and Commerce's staging observer reads it.
        $extensions = $this->createStub(FieldExtensions::class);
        $extensions->method('prepareField')->willReturnArgument(0);
        $extensions->method('validation')->willReturn([]);
        $fields = $this->fields($extensions);
        $field = $this->createStub(Field::class);
        $field->method('getName')->willReturn('is_new');
        $config = ['formElement' => 'checkbox', 'dataScope' => 'is_new', 'prefer' => 'toggle',
            'component' => 'Magento_Ui/js/form/element/single-checkbox',
            'valueMap' => ['true' => '1', 'false' => '0']];

        $missing = $this->invoke($fields, 'field', $field, $config, ['entity_id' => '7'], false, '', false);
        self::assertFalse($missing['omitUntouched']);

        $stored = $this->invoke($fields, 'field', $field, $config, ['is_new' => '1'], false, '', false);
        self::assertSame('1', (string) $stored['value']);
        self::assertFalse($stored['omitUntouched']);
    }

    private function pair(string $code, array $value, array $flag): array
    {
        $configs = [
            $code => $value + [
                'dataScope' => $code, 'formElement' => 'checkbox', 'valueMap' => ['true' => '1', 'false' => '0'],
            ],
            'use_config_' . $code => $flag + [
                'dataScope' => 'use_config_' . $code, 'formElement' => 'checkbox',
                'valueMap' => ['true' => '1', 'false' => '0'],
                'imports' => ['disabled' => '${$.parentName}.' . $code . ':isUseDefault'],
            ],
        ];
        $children = [];
        foreach (array_keys($configs) as $name) {
            $field = $this->createStub(Field::class);
            $field->method('getName')->willReturn($name);
            $field->method('getChildComponents')->willReturn([]);
            $children[$name] = $field;
        }
        $group = $this->createStub(UiComponentInterface::class);
        $group->method('getChildComponents')->willReturn($children);
        $extensions = $this->createStub(FieldExtensions::class);
        $extensions->method('configuration')->willReturnCallback(
            // The group itself is a stub with no name; no field is keyed ''.
            static fn (UiComponentInterface $field): array => $configs[(string) $field->getName()] ?? []
        );

        return [$group, $extensions];
    }

    private function fields(FieldExtensions $extensions, array $flags = []): FormFields
    {
        return new FormFields(
            $this->createStub(ScopeConfigInterface::class),
            $this->createStub(Manager::class),
            $this->createStub(WysiwygConfig::class),
            $this->createStub(FixedProductTax::class),
            $this->createStub(FallbackDiagnostics::class),
            $extensions,
            [],
            [],
            $flags
        );
    }

    private function invoke(object $object, string $method, mixed ...$arguments): mixed
    {
        return (new \ReflectionMethod($object, $method))->invoke($object, ...$arguments);
    }
}
