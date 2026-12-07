<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\CustomerLinks;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class CustomerLinksTest extends TestCase
{
    private const COLUMNS = [
        'increment_id' => ['cell' => 'text'],
        'billing_name' => ['cell' => 'text'],
        'shipping_name' => ['cell' => 'text'],
        'customer_email' => ['cell' => 'text'],
        'status' => ['cell' => 'text', 'choices' => [['value' => 'new', 'label' => 'New']]],
    ];

    public function testCustomerColumnsLinkWhenTheRowHasACustomer(): void
    {
        $links = $this->links();
        $items = $links->apply('sales_order_grid', self::COLUMNS, [
            ['customer_id' => '7', 'customer_name' => 'Ada Lovelace', 'billing_name' => 'Ada  Lovelace',
                'shipping_name' => 'Charles Babbage', 'customer_email' => 'ada@example.test'],
            ['customer_id' => null, 'customer_name' => 'Guest', 'billing_name' => 'Guest', 'customer_email' => 'g@example.test'],
        ]);

        self::assertSame([
            'billing_name' => 'https://example.test/admin/customer/index/edit/id/7/',
            'customer_email' => 'https://example.test/admin/customer/index/edit/id/7/',
        ], $items[0][CustomerLinks::ROW_KEY]);
        self::assertArrayNotHasKey(CustomerLinks::ROW_KEY, $items[1]);
    }

    public function testRowsWithOnlyAnOrderReadTheirCustomersInOneQuery(): void
    {
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->expects(self::once())->method('fetchPairs')->willReturn([10 => 3]);
        $resources = $this->createStub(ResourceConnection::class);
        $resources->method('getConnection')->willReturn($connection);
        $resources->method('getTableName')->willReturnArgument(0);

        $items = $this->links(resources: $resources)->apply('sales_order_invoice_grid', self::COLUMNS, [
            ['order_id' => '10', 'customer_email' => 'ada@example.test'],
            ['order_id' => '11', 'customer_email' => 'guest@example.test'],
        ]);

        self::assertSame(
            ['customer_email' => 'https://example.test/admin/customer/index/edit/id/3/'],
            $items[0][CustomerLinks::ROW_KEY]
        );
        self::assertArrayNotHasKey(CustomerLinks::ROW_KEY, $items[1]);
    }

    public function testDeclaredColumnsAndPermissions(): void
    {
        $columns = ['author' => ['cell' => 'text'], 'email' => ['cell' => 'text']];
        $rows = [['author' => 'Ada', 'email' => 'ada@example.test', 'owner_id' => '4', 'customer_id' => '4']];
        $declared = ['review_listing' => ['author' => 'owner_id', 'email' => false]];

        $items = $this->links(columns: $declared)->apply('review_listing', $columns, $rows);
        self::assertSame(['author' => 'https://example.test/admin/customer/index/edit/id/4/'], $items[0][CustomerLinks::ROW_KEY]);

        self::assertSame($rows, $this->links(allowed: false)->apply('review_listing', $columns, $rows));
        self::assertSame($rows, $this->links(action: 'customer_index_edit')->apply('review_listing', $columns, $rows));
    }

    private function links(
        bool $allowed = true,
        string $action = 'sales_order_index',
        array $columns = [],
        ?ResourceConnection $resources = null
    ): CustomerLinks {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn($allowed);
        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(
            static fn (string $route, array $params): string => 'https://example.test/admin/' . $route . '/id/' . $params['id'] . '/'
        );
        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn($action);

        return new CustomerLinks(
            $authorization,
            $url,
            $resources ?? $this->createStub(ResourceConnection::class),
            $request,
            $columns
        );
    }
}
