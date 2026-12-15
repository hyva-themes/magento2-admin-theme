<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

use Hyva\AdminCompatibility\Model\Sales\OrderPickup;
use Hyva\AdminCompatibility\Model\Sales\OrderQuotePickup;
use Magento\Backend\Model\Session;
use Magento\Backend\Model\Session\Quote as QuoteSession;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Serialize\Serializer\Serialize;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\LayoutInterface;
use Magento\Quote\Model\Quote;
use Magento\Sales\Block\Adminhtml\Order\View;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\TestCase;

/**
 * In-store pickup classes are built for every order page and order draft, also on stores where In-Store Pickup and
 * MSI were removed with a composer replace.
 */
class OrderPickupTest extends TestCase
{
    public function testAPickupOrderShowsNoPickupPartsWithoutTheModule(): void
    {
        $objects = $this->createMock(ObjectManagerInterface::class);
        $objects->expects(self::never())->method('get');
        $objects->expects(self::never())->method('create');
        $pickup = $this->orderPickup($this->modules(false), $objects);
        $order = $this->pickupOrder();
        $view = $this->createStub(View::class);
        $view->method('getOrder')->willReturn($order);

        self::assertSame('', $pickup->location($order));
        self::assertSame([], $pickup->action($view, $this->createStub(LayoutInterface::class)));
        // A leftover stock button keeps the original page, as before.
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getBlock')->willReturn($this->createStub(AbstractBlock::class));
        self::assertNull($pickup->action($view, $layout));
        self::assertFalse($pickup->consume($order, 'proof'));
    }

    public function testADraftHasNoPickupLocationsWithoutTheModule(): void
    {
        $objects = $this->createMock(ObjectManagerInterface::class);
        $objects->expects(self::never())->method('get');
        $objects->expects(self::never())->method('create');
        $pickup = new OrderQuotePickup($this->createStub(QuoteSession::class), $this->modules(false), $objects);

        self::assertSame([], $pickup->locations($this->createStub(Quote::class)));
    }

    public function testAnotherShippingMethodNeverAsksForPickupServices(): void
    {
        $objects = $this->createMock(ObjectManagerInterface::class);
        $objects->expects(self::never())->method('get');
        $order = $this->createStub(Order::class);
        $order->method('getShippingMethod')->willReturn('flatrate_flatrate');

        self::assertSame('', $this->orderPickup($this->modules(true), $objects)->location($order));
    }

    public function testThePickupLocationIsResolvedWithTheModule(): void
    {
        if (!class_exists(\Magento\InventoryInStorePickupSales\Model\Order\GetPickupLocationCode::class)
            || !interface_exists(\Magento\InventoryApi\Api\SourceRepositoryInterface::class)
            || !class_exists(\Magento\InventoryInStorePickupSalesAdminUi\Model\IsRenderReadyForPickupButton::class)
        ) {
            self::markTestSkipped('In-Store Pickup is not installed.');
        }
        $order = $this->pickupOrder();
        $code = $this->createStub(\Magento\InventoryInStorePickupSales\Model\Order\GetPickupLocationCode::class);
        $code->method('execute')->willReturn('shop');
        $source = $this->createStub(\Magento\InventoryApi\Api\Data\SourceInterface::class);
        $source->method('getName')->willReturn('Main Street');
        $sources = $this->createStub(\Magento\InventoryApi\Api\SourceRepositoryInterface::class);
        $sources->method('get')->willReturn($source);
        $objects = $this->createStub(ObjectManagerInterface::class);
        $objects->method('get')->willReturnMap([
            [\Magento\InventoryInStorePickupSales\Model\Order\GetPickupLocationCode::class, $code],
            [\Magento\InventoryApi\Api\SourceRepositoryInterface::class, $sources],
        ]);

        self::assertSame('Main Street', $this->orderPickup($this->modules(true), $objects)->location($order));
    }

    private function orderPickup(Manager $modules, ObjectManagerInterface $objects): OrderPickup
    {
        return new OrderPickup(
            $modules,
            $objects,
            $this->createStub(AuthorizationInterface::class),
            $this->createStub(Session::class),
            $this->createStub(Serialize::class)
        );
    }

    private function modules(bool $enabled): Manager
    {
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturn($enabled);
        return $modules;
    }

    private function pickupOrder(): Order
    {
        $order = $this->createStub(Order::class);
        $order->method('getShippingMethod')->willReturn(OrderQuotePickup::METHOD);
        $order->method('getId')->willReturn(7);
        return $order;
    }
}
