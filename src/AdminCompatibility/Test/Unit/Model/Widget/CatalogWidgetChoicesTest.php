<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Widget;

use Hyva\AdminCompatibility\Model\Product\SelectorFields;
use Hyva\AdminCompatibility\Model\Widget\CatalogWidgetChoices;
use Magento\Catalog\Model\Product\Type;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\LayoutFactory;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class CatalogWidgetChoicesTest extends TestCase
{
    public function testCategoryOptionsLeaveOutASingleRootFromEveryPath(): void
    {
        self::assertSame([
            ['value' => '2', 'label' => 'Default Category'],
            ['value' => '3', 'label' => 'Bedroom'],
            ['value' => '4', 'label' => 'Bedroom › Beds'],
            ['value' => '5', 'label' => 'Default Category Extras › Lamps'],
        ], CatalogWidgetChoices::pathOptions([
            ['id' => '2', 'title' => 'Default Category', 'identifier' => ''],
            ['id' => '3', 'title' => 'Bedroom', 'identifier' => 'Default Category'],
            ['id' => '4', 'title' => 'Beds', 'identifier' => 'Default Category › Bedroom'],
            ['id' => '5', 'title' => 'Lamps', 'identifier' => 'Default Category Extras'],
        ]));
    }

    public function testCategoryOptionsKeepEveryRootWhenThereAreSeveral(): void
    {
        self::assertSame([
            ['value' => '2', 'label' => 'Home'],
            ['value' => '3', 'label' => 'Outlet'],
            ['value' => '4', 'label' => 'Outlet › Beds'],
        ], CatalogWidgetChoices::pathOptions([
            ['id' => '2', 'title' => 'Home', 'identifier' => ''],
            ['id' => '3', 'title' => 'Outlet', 'identifier' => ''],
            ['id' => '4', 'title' => 'Beds', 'identifier' => 'Outlet'],
        ]));
    }

    public function testTheProductSelectorQueryIsValidatedBeforeAnyProductIsRead(): void
    {
        $layouts = $this->createMock(LayoutFactory::class);
        $layouts->expects(self::never())->method('create');
        $choices = $this->choices(['hyva_admin_widget_chooser' => '1', 'hyva_product_selector' => '1', 'hyva_product_type' => 'unknown'], $layouts);

        self::assertNull($choices->read('product'));
    }

    public function testCategoryOptionsNeedTheWidgetPermission(): void
    {
        $layouts = $this->createMock(LayoutFactory::class);
        $layouts->expects(self::never())->method('create');

        self::assertNull($this->choices([], $layouts, false)->categoryOptions());
    }

    private function choices(array $params, LayoutFactory $layouts, bool $allowed = true): CatalogWidgetChoices
    {
        $request = $this->createStub(Http::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $name, mixed $default = null): mixed => $params[$name] ?? $default
        );
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn($allowed);
        $types = $this->createStub(Type::class);
        $types->method('getOptionArray')->willReturn(['simple' => 'Simple Product']);
        $types->method('getCompositeTypes')->willReturn([]);

        return new CatalogWidgetChoices(
            $request,
            $layouts,
            $authorization,
            $types,
            new SelectorFields($types),
            $this->createStub(PriceCurrencyInterface::class)
        );
    }
}
