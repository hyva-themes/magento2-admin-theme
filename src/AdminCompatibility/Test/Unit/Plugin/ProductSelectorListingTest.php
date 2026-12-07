<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Plugin;

use Hyva\AdminCompatibility\Model\Product\SelectorFields;
use Hyva\AdminCompatibility\Plugin\ProductSelectorListing;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Ui\DataProvider\Product\ProductDataProvider;
use Magento\Framework\App\RequestInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class ProductSelectorListingTest extends TestCase
{
    public function testOtherListingRequestsAreLeftAlone(): void
    {
        $fields = $this->createMock(SelectorFields::class);
        $fields->expects(self::never())->method('prepare');
        $fields->expects(self::never())->method('describe');
        $provider = $this->createMock(ProductDataProvider::class);
        $provider->expects(self::never())->method('getCollection');
        $plugin = new ProductSelectorListing($this->request([]), $fields);

        $plugin->beforeGetData($provider);
        $data = ['totalRecords' => 1, 'items' => [['entity_id' => '1']]];
        self::assertSame($data, $plugin->afterGetData($provider, $data));
    }

    public function testTheSelectorPreparesTheCollectionAndDescribesEachRow(): void
    {
        $query = ['search' => 'oak', 'type' => null, 'status' => null];
        $collection = $this->createStub(Collection::class);
        $collection->method('isLoaded')->willReturn(false);
        $provider = $this->createStub(ProductDataProvider::class);
        $provider->method('getCollection')->willReturn($collection);
        $fields = $this->createMock(SelectorFields::class);
        $fields->method('query')->willReturn($query);
        $fields->expects(self::once())->method('prepare')->with($collection, $query);
        $fields->method('describe')->willReturnCallback(static fn (array $row): array => $row + ['type_text' => 'Simple']);
        $plugin = new ProductSelectorListing($this->request(['hyva_product_selector' => '1']), $fields);

        $plugin->beforeGetData($provider);

        self::assertSame(
            ['totalRecords' => 1, 'items' => [['entity_id' => '1', 'type_text' => 'Simple']]],
            $plugin->afterGetData($provider, ['totalRecords' => 1, 'items' => [['entity_id' => '1']]])
        );
    }

    public function testAnInvalidQueryIsIgnored(): void
    {
        $fields = $this->createMock(SelectorFields::class);
        $fields->method('query')->willReturn(null);
        $fields->expects(self::never())->method('prepare');
        $provider = $this->createMock(ProductDataProvider::class);
        $provider->expects(self::never())->method('getCollection');

        (new ProductSelectorListing($this->request(['hyva_product_selector' => '1']), $fields))->beforeGetData($provider);
    }

    private function request(array $params): RequestInterface
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(static fn (string $name, mixed $default = null) => $params[$name] ?? $default);

        return $request;
    }
}
