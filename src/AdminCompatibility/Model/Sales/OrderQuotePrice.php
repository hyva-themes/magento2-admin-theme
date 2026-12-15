<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\Grid\LayoutProbe;
use Hyva\AdminFoundation\Model\StockClass;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Quote\Model\Quote\Item;
use Magento\Sales\Block\Adminhtml\Order\Create\Items;
use Magento\Sales\Block\Adminhtml\Order\Create\Items\Grid;
use Magento\Tax\Block\Item\Price\Renderer as TaxRenderer;
use Magento\Tax\Helper\Data as Tax;
use Magento\Weee\Block\Item\Price\Renderer as FixedTaxRenderer;
use Magento\Weee\Helper\Data as FixedTax;

class OrderQuotePrice
{
    // Bundle::TYPE_CODE, spelled out: reading the constant would load the optional Bundle module for every item.
    private const BUNDLE = 'bundle';
    private const RENDERERS = [
        'Magento_Sales' => Grid::class,
        'Magento_Tax' => TaxRenderer::class,
        'Magento_Weee' => FixedTaxRenderer::class,
    ];

    /**
     * @param array<string, array{class: string, template: string}> $itemControls Children other modules add to the
     *        quote items grid that a native order control renders instead (Adobe Commerce gift card accounts).
     */
    public function __construct(
        private readonly LayoutProbe $probe,
        private readonly Tax $tax,
        private readonly PriceCurrencyInterface $currency,
        private readonly Manager $modules,
        private readonly ObjectManagerInterface $objects,
        private readonly StockSalesItem $salesItem,
        private readonly array $itemControls = []
    ) {
    }

    /**
     * The declared control block of the quote items grid, or null when the grid does not hold it.
     */
    public function itemControl(Grid $grid, string $name): ?AbstractBlock
    {
        $block = $grid->getChildBlock($name);
        $declaration = $this->itemControls[$name] ?? null;

        return $block instanceof AbstractBlock && $declaration
            && in_array($block::class, [$declaration['class'], $declaration['class'] . '\\Interceptor'], true)
            && $block->getTemplate() === $declaration['template']
            && !$grid->getLayout()->getChildNames($block->getNameInLayout())
            ? $block : null;
    }

    public function grid(ThemeInterface $theme): ?Grid
    {
        $layout = $this->probe->build(
            $theme,
            'hyva_admin_order_quote_price',
            ['admin-1column', 'default', 'sales_order_create_load_block_items']
        );
        $items = $layout->getBlock('items');
        $grid = $layout->getBlock('items_grid');
        if (!StockClass::is($items, Items::class)
            || $items->getTemplate() !== 'Magento_Sales::order/create/items.phtml'
            || $layout->getChildNames('items') !== ['items_grid']
            || !StockClass::is($grid, Grid::class)
            || $grid->getTemplate() !== 'Magento_Sales::order/create/items/grid.phtml'
            || array_diff($layout->getChildNames('items_grid'), ['coupons', 'popup_window', ...array_keys($this->itemControls)])
        ) {
            return null;
        }
        foreach (array_keys($this->itemControls) as $name) {
            if ($grid->getChildBlock($name) && !$this->itemControl($grid, $name)) {
                return null;
            }
        }
        return $grid;
    }

    public function prices(Grid $grid, Item $item): ?array
    {
        foreach (['item_unit_price' => 'unit', 'item_row_total_with_discount' => 'total'] as $name => $template) {
            $block = $grid->getLayout()->getBlock($name);
            if (!$block instanceof Template) {
                return null;
            }
            $module = strstr((string) $block->getTemplate(), '::', true);
            $class = self::RENDERERS[$module] ?? null;
            if (!$class || !$this->salesItem->matches($block, $class, "$module::order/create/items/price/$template.phtml")
                || ($block instanceof TaxRenderer && $block->getZone() !== 'cart')) {
                return null;
            }
        }

        $price = $this->salesItem->priceText($grid->getItemUnitPriceHtml($item));
        $total = $this->salesItem->priceText($grid->getItemRowTotalWithDiscountHtml($item));
        if ($price === '' || $total === '') {
            return null;
        }
        return [
            'detailedPrice' => str_contains($price, "\n") || str_contains($total, "\n") || $this->hasFixedTax($item),
            'price' => $price,
            'total' => $total,
        ];
    }

    public function describe(Grid $grid, Item $item): ?array
    {
        if (!$grid->canApplyCustomPrice($item)) {
            return null;
        }
        return [
            'active' => $grid->usedCustomPriceForItem($item),
            'value' => number_format((float) $grid->getOriginalEditablePrice($item), 4, '.', ''),
            'currency' => (string) $item->getQuote()->getQuoteCurrencyCode(),
            'includesTax' => $this->tax->priceIncludesTax($item->getQuote()->getStore()),
        ];
    }

    public function tiers(Grid $grid, Item $item): array
    {
        if ($grid->usedCustomPriceForItem($item)) {
            return [];
        }

        $quote = $item->getQuote();
        $product = $item->getProduct();
        if ($product->getCustomerGroupId() === null
            || (int) $product->getCustomerGroupId() !== (int) $quote->getCustomerGroupId()
        ) {
            $product = clone $product;
            $product->setCustomerGroupId($quote->getCustomerGroupId());
        }
        $prices = $product->getTierPrice();
        if (!is_array($prices) || !$product->getData('tier_price')) {
            return [];
        }

        $bundle = $item->getProductType() === self::BUNDLE;
        $tiers = [];
        foreach ($prices as $price) {
            $quantity = $price['price_qty'] ?? null;
            if (!is_numeric($quantity) || (float) $quantity <= 0) {
                continue;
            }
            $quantity = (float) $quantity;
            $value = $bundle ? $product->getTierPrice($quantity) : ($price['website_price'] ?? null);
            if (!is_numeric($value) || (float) $value < 0 || ($bundle && (float) $value === 0.0)) {
                continue;
            }
            $tiers[] = $bundle
                ? __('%1+ at %2% off each', $quantity, (float) $value)
                : __('%1+ at %2 each', $quantity, $this->currency->convertAndFormat(
                    (float) $value,
                    false,
                    PriceCurrencyInterface::DEFAULT_PRECISION,
                    $quote->getStore(),
                    $quote->getQuoteCurrencyCode()
                ));
        }
        return $tiers;
    }

    public function valid(mixed $price, string|float $qty): bool
    {
        return is_string($price) && preg_match('/\A[0-9]{1,16}(?:\.[0-9]{1,4})?\z/', $price)
            && (float) $price * (float) $qty < 1.0e16;
    }

    /**
     * Magento_Weee is often removed with a composer replace; without it no fixed product tax applies.
     */
    private function hasFixedTax(Item $item): bool
    {
        return $this->modules->isEnabled('Magento_Weee') && class_exists(FixedTax::class)
            && $this->objects->get(FixedTax::class)->getApplied($item);
    }
}
