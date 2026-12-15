<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Inventory;

use Hyva\AdminCompatibility\Model\Inventory\InventorySources;
use Magento\CatalogInventory\Api\StockConfigurationInterface;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\TestCase;

class InventorySourcesTest extends TestCase
{
    public function testWithoutMsiTheStoreHasOneSourceAndTheLegacyStockDecidesQuantities(): void
    {
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturn(false);
        $objects = $this->createMock(ObjectManagerInterface::class);
        $objects->expects(self::never())->method('get');
        $stock = $this->createStub(StockConfigurationInterface::class);
        $stock->method('isQty')->willReturnMap([['simple', true], ['configurable', false]]);
        $inventory = new InventorySources($modules, $objects, $stock);

        self::assertFalse($inventory->isAvailable());
        self::assertTrue($inventory->isSingleSourceMode());
        self::assertTrue($inventory->isSourceItemManagementAllowed('simple'));
        self::assertFalse($inventory->isSourceItemManagementAllowed('configurable'));
        self::assertFalse($inventory->has(StockConfigurationInterface::class));
    }

    public function testWithMsiItsServicesDecide(): void
    {
        $single = \Magento\InventoryCatalogApi\Model\IsSingleSourceModeInterface::class;
        $management = \Magento\InventoryConfigurationApi\Model\IsSourceItemManagementAllowedForProductTypeInterface::class;
        if (!interface_exists($single) || !interface_exists($management)) {
            self::markTestSkipped('MSI is not installed.');
        }
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturn(true);
        $mode = $this->createStub($single);
        $mode->method('execute')->willReturn(false);
        $allowed = $this->createStub($management);
        $allowed->method('execute')->willReturn(false);
        $objects = $this->createStub(ObjectManagerInterface::class);
        $objects->method('get')->willReturnMap([[$single, $mode], [$management, $allowed]]);
        $stock = $this->createStub(StockConfigurationInterface::class);
        $stock->method('isQty')->willReturn(true);
        $inventory = new InventorySources($modules, $objects, $stock);

        self::assertTrue($inventory->isAvailable());
        self::assertFalse($inventory->isSingleSourceMode());
        self::assertFalse($inventory->isSourceItemManagementAllowed('simple'));
        self::assertTrue($inventory->has($single));
        self::assertFalse($inventory->has('Magento\\InventoryRemovedAdminUi\\Model\\Service'));
    }
}
