<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

use Hyva\AdminCompatibility\Model\Grid\LayoutProbe;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\Sales\OrderDateOptions;
use Hyva\AdminCompatibility\Model\Sales\OrderFileOptions;
use Hyva\AdminCompatibility\Model\Sales\OrderProductConfiguration;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Helper\Product\Configuration\ConfigurationInterface;
use Magento\Catalog\Helper\Product\ConfigurationPool;
use Magento\Catalog\Model\Product;
use Magento\ConfigurableProduct\Helper\Data as ConfigurableData;
use Magento\ConfigurableProduct\Model\ConfigurableAttributeData;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class OrderProductConfigurationTest extends TestCase
{
    public function testConfigurableAttributesAreListedOnceWhenMagentosPluginAlreadyAddedThem(): void
    {
        $fabric = ['label' => 'Fabric', 'value' => 'Bouclé'];
        $engraving = ['label' => 'Engraving', 'value' => 'A &amp; B'];
        $helper = $this->createStub(ConfigurationInterface::class);
        $helper->method('getOptions')->willReturn([$fabric, $engraving]);
        $pool = $this->createStub(ConfigurationPool::class);
        $pool->method('getByProductType')->willReturn($helper);

        $type = $this->createStub(Configurable::class);
        $type->method('getOrderOptions')->willReturn(['attributes_info' => [$fabric]]);
        $product = $this->createStub(Product::class);
        $product->method('getTypeInstance')->willReturn($type);
        $quote = $this->createStub(Quote::class);
        $quote->method('getStoreId')->willReturn(1);
        $item = $this->createStub(Item::class);
        $item->method('getProductType')->willReturn(Configurable::TYPE_CODE);
        $item->method('getProduct')->willReturn($product);
        $item->method('getQuote')->willReturn($quote);

        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(0);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);

        $configuration = new OrderProductConfiguration(
            $this->createStub(ProductRepositoryInterface::class),
            new LayoutProbe($this->createStub(ProcessorFactory::class), $this->createStub(LegacyLayoutFactory::class)),
            $this->createStub(ConfigurableData::class),
            $this->createStub(ConfigurableAttributeData::class),
            $pool,
            $stores,
            $this->createStub(PriceCurrencyInterface::class),
            $this->createStub(OrderDateOptions::class),
            $this->createStub(OrderFileOptions::class)
        );

        self::assertSame(
            [['label' => 'Fabric', 'value' => 'Bouclé'], ['label' => 'Engraving', 'value' => 'A & B']],
            $configuration->summarize($item)
        );
    }
}
