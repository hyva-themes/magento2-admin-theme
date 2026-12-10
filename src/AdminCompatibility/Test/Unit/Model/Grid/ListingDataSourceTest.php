<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\ListingDataSource;
use Magento\Framework\Config\DataInterface;
use Magento\Ui\Component\DataSource;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Config\DataFactory;
use PHPUnit\Framework\TestCase;

class ListingDataSourceTest extends TestCase
{
    public function testAcceptsTheStockProvider(): void
    {
        self::assertNull($this->model(['component' => 'Magento_Ui/js/grid/provider'])->unsupportedComponent('vendor_listing'));
    }

    public function testAcceptsADataSourceWithoutItsOwnComponent(): void
    {
        self::assertNull($this->model([])->unsupportedComponent('vendor_listing'));
    }

    public function testRejectsACustomProvider(): void
    {
        self::assertSame(
            'Vendor_Module/js/grid/provider',
            $this->model(['component' => 'Vendor_Module/js/grid/provider'])->unsupportedComponent('vendor_listing')
        );
    }

    public function testRejectsACustomProviderDeclaredInTheJsConfiguration(): void
    {
        $model = $this->model([], ['data' => ['js_config' => ['component' => 'Vendor_Module/js/grid/provider']]]);

        self::assertSame('Vendor_Module/js/grid/provider', $model->unsupportedComponent('vendor_listing'));
    }

    public function testAcceptsADeclaredCompatibleProvider(): void
    {
        $model = $this->model(['component' => 'Vendor_Module/js/grid/provider'], [], ['vendor' => 'Vendor_Module/js/grid/provider']);

        self::assertNull($model->unsupportedComponent('vendor_listing'));
    }

    private function model(array $attributes, array $arguments = [], array $compatible = []): ListingDataSource
    {
        $definition = ['children' => [
            'vendor_listing_columns' => ['attributes' => ['class' => Columns::class, 'component' => 'Vendor_Module/js/columns']],
            'vendor_listing_data_source' => [
                'attributes' => ['class' => DataSource::class] + $attributes,
                'arguments' => $arguments,
            ],
        ]];
        $data = $this->createStub(DataInterface::class);
        $data->method('get')->willReturn($definition);
        $factory = $this->createStub(DataFactory::class);
        $factory->method('create')->willReturn($data);

        return new ListingDataSource($factory, $compatible);
    }
}
