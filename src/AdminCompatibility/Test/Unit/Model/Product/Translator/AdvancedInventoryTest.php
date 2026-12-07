<?php

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Product\Translator;

use Hyva\AdminCompatibility\Model\Product\Translator\AdvancedInventory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AdvancedInventoryTest extends TestCase
{
    private const DEFERRED = [
        'backordersField' => 'ns = ${ $.ns }, index=backorders',
        'formElement' => 'container',
        'dataScope' => 'stock_data',
        'visible' => false,
        'imports' => [
            'visibilityBackordersChanged' => '${$.backordersField}:value',
            'valueBackordersChanged' => '${$.backordersField}:visible',
        ],
    ];

    public function testFollowsTheStockFieldThatShowsAConditionalGroup(): void
    {
        $controller = $this->controller(self::DEFERRED, ['backorders' => ['depends' => ['manage_stock']]]);

        self::assertSame('backorders', $controller);
    }

    #[DataProvider('unsupportedGroups')]
    public function testRejectsAGroupThatDependsOnMoreThanTheStockField(array $config, array $data): void
    {
        self::assertNull($this->controller($config, $data));
    }

    public static function unsupportedGroups(): array
    {
        return [
            'another listener' => [
                array_replace_recursive(self::DEFERRED, ['imports' => ['disabled' => '${$.provider}:data.product.sku']]),
                ['backorders' => ['depends' => []]],
            ],
            'another data scope' => [['dataScope' => 'product'] + self::DEFERRED, ['backorders' => ['depends' => []]]],
            'field in another form' => [
                ['backordersField' => 'ns = other_form, index=backorders'] + self::DEFERRED,
                ['backorders' => ['depends' => []]],
            ],
        ];
    }

    private function controller(array $config, array $data = []): ?string
    {
        $translator = new AdvancedInventory(['Magento_ScalableInventory/js/components/deferred-stock-update' => 'backordersField']);
        return (new \ReflectionMethod($translator, 'controller'))->invoke($translator, $config, 'backordersField');
    }
}
