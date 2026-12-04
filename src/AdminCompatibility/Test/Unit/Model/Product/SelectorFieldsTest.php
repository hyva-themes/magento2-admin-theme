<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Product;

use Hyva\AdminCompatibility\Model\Product\SelectorFields;
use Magento\Catalog\Model\Product\Type;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class SelectorFieldsTest extends TestCase
{
    private SelectorFields $fields;

    protected function setUp(): void
    {
        $types = $this->createStub(Type::class);
        $types->method('getOptionArray')->willReturn(['simple' => 'Simple Product', 'configurable' => 'Configurable Product']);
        $types->method('getCompositeTypes')->willReturn(['configurable', 'bundle', 'grouped']);
        $this->fields = new SelectorFields($types);
    }

    public function testTheQueryAcceptsOnlyKnownTypesAndStatuses(): void
    {
        self::assertSame(
            ['search' => 'oak bench', 'type' => 'simple', 'status' => 2],
            $this->fields->query($this->request(['hyva_product_search' => '  oak bench ', 'hyva_product_type' => 'simple', 'hyva_product_status' => '2']))
        );
        self::assertSame(['search' => '', 'type' => null, 'status' => null], $this->fields->query($this->request([])));
        self::assertNull($this->fields->query($this->request(['hyva_product_type' => 'virtual-ish'])));
        self::assertNull($this->fields->query($this->request(['hyva_product_status' => '9'])));
        self::assertNull($this->fields->query($this->request(['hyva_product_search' => ['name' => 'x']])));
        self::assertNull($this->fields->query($this->request(['hyva_product_search' => str_repeat('a', 256)])));
    }

    public function testRowsGainReadableLabelsAndCompositeProductsHaveNoQuantity(): void
    {
        $simple = $this->fields->describe(['type_id' => 'simple', 'status' => '1', 'visibility' => '4', 'qty' => '12.0000']);
        self::assertSame('Simple Product', $simple['type_text']);
        self::assertSame('Enabled', $simple['status_text']);
        self::assertSame('Catalog, Search', $simple['visibility_text']);
        self::assertSame('12.0000', $simple['qty']);

        $configurable = $this->fields->describe(['type_id' => 'configurable', 'status' => '2', 'qty' => '0', 'status_text' => 'Off']);
        self::assertSame('Configurable Product', $configurable['type_text']);
        self::assertSame('Off', $configurable['status_text'], 'A label the listing already provides is kept');
        self::assertNull($configurable['qty']);
        self::assertNull($configurable['visibility_text']);
    }

    public function testPrepareSearchesNameOrSkuAndFiltersTypeAndStatus(): void
    {
        $collection = $this->collection(true);
        $filters = [];
        $collection->method('addAttributeToFilter')->willReturnCallback(
            function (mixed $attribute, mixed $condition = null, string $join = 'inner') use (&$filters, $collection) {
                $filters[] = [$attribute, $condition, $join];
                return $collection;
            }
        );
        $collection->expects(self::once())->method('addAttributeToSelect')
            ->with(['name', 'sku', 'status', 'visibility', 'price', 'thumbnail'])->willReturnSelf();
        $collection->expects(self::once())->method('joinField')
            ->with('qty', 'cataloginventory_stock_item', 'qty', 'product_id=entity_id', '{{table}}.stock_id=1', 'left')
            ->willReturnSelf();

        $this->fields->prepare($collection, ['search' => '50%_off', 'type' => 'simple', 'status' => 1]);

        self::assertSame([
            [[['attribute' => 'name', 'like' => '%50\%\_off%'], ['attribute' => 'sku', 'like' => '%50\%\_off%']], null, 'left'],
            ['type_id', 'simple', 'inner'],
            ['status', 1, 'inner'],
        ], $filters);
    }

    public function testAListingThatAlreadyShowsQuantityKeepsItsOwnJoin(): void
    {
        $collection = $this->collection(true);
        $collection->method('joinField')->willThrowException(new LocalizedException(__('A joined field with this alias is already declared.')));
        $collection->expects(self::never())->method('addAttributeToFilter');

        $this->fields->prepare($collection, ['search' => '', 'type' => null, 'status' => null]);
    }

    public function testWithoutMagentoInventoryNoQuantityIsJoined(): void
    {
        $collection = $this->collection(false);
        $collection->expects(self::never())->method('joinField');

        $this->fields->prepare($collection, ['search' => '', 'type' => null, 'status' => null]);
    }

    private function collection(bool $stock): Collection
    {
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('isTableExists')->willReturn($stock);
        $collection = $this->createMock(Collection::class);
        $collection->method('getConnection')->willReturn($connection);
        $collection->method('getTable')->willReturnArgument(0);
        $collection->method('addAttributeToSelect')->willReturnSelf();

        return $collection;
    }

    private function request(array $params): RequestInterface
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(static fn (string $name, mixed $default = null) => $params[$name] ?? $default);

        return $request;
    }
}
