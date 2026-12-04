<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\RowActions;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class RowActionsTest extends TestCase
{
    public function testEachResourceIsCheckedOncePerPage(): void
    {
        $url = $this->createStub(UrlInterface::class);
        $url->method('getBaseUrl')->willReturn('https://example.test/');
        $url->method('getAreaFrontName')->willReturn('admin');
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->expects(self::exactly(2))->method('isAllowed')->willReturnMap([
            ['Magento_Catalog::products', null, true],
            ['Magento_Catalog::products_delete', null, false],
        ]);
        $actions = new RowActions($url, $authorization, linkResources: [
            'catalog/product/edit' => 'Magento_Catalog::products',
            'catalog/product/view' => 'Magento_Catalog::products',
            'catalog/product/remove' => 'Magento_Catalog::products_delete',
        ]);
        $rows = array_map(static fn (int $id): array => ['actions' => [
            'edit' => ['href' => "https://example.test/admin/catalog/product/edit/id/$id/", 'label' => 'Edit'],
            'view' => ['href' => "/admin/catalog/product/view/id/$id/", 'label' => 'View'],
            'remove' => ['href' => "https://example.test/admin/catalog/product/remove/id/$id/", 'label' => 'Remove'],
        ]], [1, 2, 3]);

        $prepared = $actions->prepare(['actions' => ['cell' => 'actions']], $rows);

        self::assertSame([['edit', 'view'], ['edit', 'view'], ['edit', 'view']], array_map(
            static fn (array $row): array => array_keys($row['actions']),
            $prepared['items']
        ));
    }
}
