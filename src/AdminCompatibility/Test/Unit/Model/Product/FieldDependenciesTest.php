<?php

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
use PHPUnit\Framework\TestCase;

class FieldDependenciesTest extends TestCase
{
    private const WEIGHT = 'Magento_GiftCard/component/weight-input';
    private const CARD_TYPE = 'product_form.product_form.product-details.container_giftcard_type.giftcard_type:value';

    public function testFollowsASwitchThatMagentoImportsAsNotChecked(): void
    {
        $config = ['imports' => ['disabled' => '!ns = ${ $.ns }, index = allow_open_amount:checked', '__disableTmpl' => ['disabled' => false]]];

        self::assertSame('allow_open_amount', $this->invoke($this->fields(), 'checkedImport', $config));
        self::assertArrayNotHasKey('imports', $config);
    }

    public function testKeepsOtherImportsForTheFieldToRefuse(): void
    {
        $config = ['imports' => ['disabled' => 'ns = ${ $.ns }, index = allow_open_amount:checked']];

        self::assertNull($this->invoke($this->fields(), 'checkedImport', $config));
        self::assertArrayHasKey('imports', $config);
    }

    public function testComparesWithTheFieldTheRuleNames(): void
    {
        $config = ['validation' => ['validate-number' => true, 'greater-than-equals-to' => "[name*='open_amount_min']"]];
        self::assertSame('open_amount_min', $this->invoke($this->fields(), 'minimumRule', $config));
        self::assertSame(['validate-number' => true], $config['validation']);

        $other = ['validation' => ['greater-than-equals-to' => '#price']];
        self::assertNull($this->invoke($this->fields(), 'minimumRule', $other));
        self::assertArrayHasKey('greater-than-equals-to', $other['validation']);
    }

    public function testAliasDropsOnlyTheDeclaredImports(): void
    {
        $fields = $this->fields([self::WEIGHT => [
            'as' => 'Magento_Ui/js/form/element/abstract', 'dataScope' => 'weight', 'imports' => ['isVirtual' => self::CARD_TYPE],
        ]]);
        $disabled = '!${$.provider}:data.product.product_has_weight:value';

        $node = $this->createStub(UiComponentInterface::class);
        $config = ['component' => self::WEIGHT, 'dataScope' => 'weight', 'imports' => ['disabled' => $disabled, 'isVirtual' => self::CARD_TYPE]];
        $config = $this->invoke($fields, 'alias', $node, $config);
        self::assertSame(['component' => 'Magento_Ui/js/form/element/abstract', 'dataScope' => 'weight', 'imports' => ['disabled' => $disabled]], $config);

        $other = ['component' => self::WEIGHT, 'dataScope' => 'weight', 'imports' => ['isVirtual' => 'other:value']];
        self::assertNull($this->invoke($fields, 'alias', $node, $other));
    }

    private function fields(array $aliases = []): FormFields
    {
        return new FormFields(
            $this->createStub(ScopeConfigInterface::class),
            $this->createStub(Manager::class),
            $this->createStub(WysiwygConfig::class),
            $this->createStub(FixedProductTax::class),
            $this->createStub(FallbackDiagnostics::class),
            $this->createStub(FieldExtensions::class),
            componentAliases: $aliases
        );
    }

    private function invoke(object $object, string $method, mixed &...$arguments): mixed
    {
        return (new \ReflectionMethod($object, $method))->invokeArgs($object, $arguments);
    }
}
