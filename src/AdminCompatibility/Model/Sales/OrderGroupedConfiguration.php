<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Type;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Downloadable\Model\Product\Type as DownloadableType;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\GroupedProduct\Block\Adminhtml\Product\Composite\Fieldset\Grouped;
use Magento\GroupedProduct\Model\Product\Type\Grouped as GroupedType;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;

class OrderGroupedConfiguration implements OrderCompositeConfigurationInterface
{
    private const FIELDSET = 'product.composite.fieldset.grouped';
    private const TEMPLATE = 'Magento_GroupedProduct::catalog/product/composite/fieldset/grouped.phtml';

    public function __construct(
        private readonly StockRegistryInterface $stock,
        private readonly PriceCurrencyInterface $currency
    ) {
    }

    public function prepare(Product $product, Quote $quote, LayoutInterface $layout, ?DataObject $saved = null): ?array
    {
        $block = $layout->getBlock(self::FIELDSET);
        $savedQuantities = $saved?->getSuperGroup() ?? [];
        if ($product->getTypeId() !== GroupedType::TYPE_CODE || $product->getOptions() || !is_array($savedQuantities)
            || !$block instanceof Grouped || !in_array($block::class, [Grouped::class, Grouped::class . '\\Interceptor'], true)
            || $block->getTemplate() !== self::TEMPLATE || $layout->getChildNames(self::FIELDSET)
        ) {
            return null;
        }
        foreach ($savedQuantities as $id => $qty) {
            if (!preg_match('/\A[1-9][0-9]{0,9}\z/', (string) $id) || !is_numeric($qty) || !is_finite((float) $qty)
                || (float) $qty < 0) {
                return null;
            }
        }

        $block->setProduct($product);
        $store = $quote->getStore();
        $website = (int) $store->getWebsiteId();
        $items = [];
        foreach ($block->getAssociatedProducts() as $child) {
            if (!$child instanceof Product || !$child->getId()
                || !in_array($child->getTypeId(), [Type::TYPE_SIMPLE, Type::TYPE_VIRTUAL, DownloadableType::TYPE_DOWNLOADABLE], true)
            ) {
                return null;
            }
            $id = (int) $child->getId();
            $available = $product->isSalable() && $child->isSalable();
            if (!$available && (float) ($savedQuantities[$id] ?? 0) > 0) {
                return null;
            }
            $items[$id] = [
                'name' => (string) $child->getName(),
                'sku' => (string) $child->getSku(),
                'price' => $this->currency->convertAndFormat(
                    $child->getFinalPrice(1),
                    false,
                    PriceCurrencyInterface::DEFAULT_PRECISION,
                    $store,
                    $quote->getQuoteCurrencyCode()
                ),
                'qty' => $available ? (float) ($savedQuantities[$id] ?? $child->getQty()) : 0.0,
                'decimal' => (bool) $this->stock->getStockItem($id, $website)->getIsQtyDecimal(),
                'available' => $available,
            ];
        }
        if (array_filter(array_diff_key($savedQuantities, $items), static fn ($qty): bool => (float) $qty > 0)) {
            return null;
        }

        return in_array(true, array_column($items, 'available'), true) ? ['items' => $items] : null;
    }

    public function fields(): array
    {
        return ['super_group'];
    }

    public function payload(array $configuration, array $submitted): array
    {
        $quantities = $submitted['super_group'] ?? [];
        $items = $configuration['items'];
        if (!is_array($quantities) || array_diff_key($quantities, $items)) {
            throw new InputException(__('The available products changed. Open the group again.'));
        }

        $selected = false;
        $payload = [];
        foreach ($items as $id => $item) {
            $qty = $quantities[$id] ?? '';
            if ($qty === '') {
                $qty = '0';
            }
            if (!is_string($qty) || !preg_match('/\A[0-9]{1,8}(?:\.[0-9]{1,4})?\z/', $qty)
                || (!$item['available'] && (float) $qty > 0)
                || (!$item['decimal'] && floor((float) $qty) !== (float) $qty)
            ) {
                throw new InputException(__('Enter a valid quantity for %1.', $item['name']));
            }
            // Explicit zeroes stop Magento from adding omitted children at their default quantities.
            $payload[$id] = $qty;
            $selected = $selected || (float) $qty > 0;
        }
        if (!$selected && empty($configuration['wishlist'])) {
            throw new InputException(__('Enter a quantity for at least one product.'));
        }

        return ['super_group' => $payload];
    }

    public function acceptsItem(Item $item): bool
    {
        return false;
    }
}
