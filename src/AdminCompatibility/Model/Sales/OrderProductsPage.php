<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\Grid\LegacyGrid;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Sales\Block\Adminhtml\Order\Create\Search;
use Magento\Sales\Block\Adminhtml\Order\Create\Search\Grid;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class OrderProductsPage
{
    public const HANDLE = 'hyva_admin_order_products';

    public function __construct(
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly LegacyGrid $translator,
        private readonly OrderQuoteProducts $products,
        private readonly OrderQuotePrice $prices,
        private readonly OrderQuoteCoupon $coupons,
        private readonly OrderQuoteCurrency $currencies,
        private readonly OrderCustomerActivity $activity,
        private readonly OrderCustomerActivityMove $moves,
        private readonly OrderCustomerActivityReturn $returns,
        private readonly OrderProductConfiguration $configuration,
        private readonly PriceCurrencyInterface $currency,
        private readonly StoreManagerInterface $stores,
        private readonly LoggerInterface $logger,
        private readonly OrderProductBatch $batch,
        private readonly OrderQuoteGiftCards $giftCards,
        private readonly OrderQuoteSku $sku
    ) {
    }

    public function prepare(Http $request, ThemeInterface $theme): ?array
    {
        $previousStore = $this->stores->getStore()->getId();
        try {
            $this->stores->setCurrentStore($this->products->storeId());
            $quote = $this->products->getQuote();
            if (!$quote) {
                return null;
            }

            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => self::HANDLE]);
            $update->load(['admin-1column', 'default', 'sales_order_create_load_block_search']);
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            $search = $layout->getBlock('search');
            $block = $layout->getBlock('search.grid');
            if (!$search instanceof Search || !$this->usesStockClass($search, Search::class)
                || $search->getTemplate() !== 'Magento_Sales::order/create/abstract.phtml'
                || $layout->getChildNames('search') !== ['search.grid']
                || !$block instanceof Grid || !$this->usesStockClass($block, Grid::class)
                || $block->getRowClickCallback() !== 'order.productGridRowClick.bind(order)'
                || $block->getCheckboxCheckCallback() !== 'order.productGridCheckboxCheck.bind(order)'
                || $block->getRowInitCallback() !== 'order.productGridRowInit.bind(order)'
                || $block->getFilterKeyPressCallback() !== 'order.productGridFilterKeyPress'
            ) {
                return null;
            }

            $block->setUseAjax(false)->setRowClickCallback('openGridRow');
            $grid = $this->translator->prepare($block, $request);
            if (!$grid || $grid['bulk'] || ($grid['columns']['qty']['cell'] ?? null) !== 'order_product'
                || !isset($grid['columns']['in_products'])
            ) {
                return null;
            }
            unset($grid['columns']['in_products'], $grid['filters']['in_products'], $grid['query']['filters']['in_products']);
            $grid['columns']['qty']['label'] = (string) __('Add to Order');
            // SKU and price are short: their compact width leaves the Add to Order controls room at 1440px with the
            // menu open, instead of pushing them past the grid's edge.
            foreach (['sku', 'price'] as $key) {
                if (isset($grid['columns'][$key])) {
                    $grid['columns'][$key]['size'] = 'compact';
                }
            }
            foreach ($grid['items'] as $key => $row) {
                if (!$row['qty']['native'] && $row['qty']['configure']) {
                    $grid['items'][$key]['qty']['configureUrl'] = $this->products->url('index', [
                        OrderAddressesPage::PARAM => 'configure',
                        OrderConfigurationPage::PRODUCT => $row['qty']['id'],
                    ]);
                }
            }
            $priceGrid = $this->prices->grid($theme);
            if (!$priceGrid || ($coupon = $this->coupons->prepare($quote, $priceGrid)) === null
                || ($currencies = $this->currencies->prepare($quote, $theme)) === null
                || ($sku = $this->sku->prepare($theme)) === null
            ) {
                return null;
            }

            $format = fn (mixed $amount): string => $this->currency->format(
                (float) $amount,
                false,
                PriceCurrencyInterface::DEFAULT_PRECISION,
                $quote->getStore(),
                $quote->getQuoteCurrencyCode()
            );
            $quoteDiscount = (float) $priceGrid->getQuoteAddress()->getDiscountAmount();
            $returns = $this->returns->choices($quote);
            $items = [];
            foreach ($quote->getAllVisibleItems() as $item) {
                $prices = $this->prices->prices($priceGrid, $item);
                if ($prices === null) {
                    return null;
                }
                $discount = (float) $item->getTotalDiscountAmount();
                $items[] = $prices + [
                    'id' => (int) $item->getId(), 'name' => (string) $item->getName(),
                    'sku' => (string) $item->getSku(), 'qty' => (float) $item->getQty(),
                    'discount' => $discount ? $format(-$discount) : '',
                    'usesDiscount' => !$item->getNoDiscount(),
                    'customPrice' => $this->prices->describe($priceGrid, $item),
                    'tierPrices' => $this->prices->tiers($priceGrid, $item),
                    'moveDestinations' => $this->moves->destinations($quote, $item, $priceGrid),
                    'returnDestination' => $returns[(int) $item->getId()] ?? null,
                    'configure' => $this->configuration->candidate($item->getProduct())
                        ? $this->products->url('index', [
                            OrderAddressesPage::PARAM => 'configure', OrderConfigurationPage::ITEM => (int) $item->getId(),
                        ]) : '',
                    'options' => $this->configuration->summarize($item),
                    'error' => $item->getHasError() ? (string) $item->getMessage() : '',
                ];
            }

            $activity = $this->activity->groups($quote, $theme);
            foreach ($activity ?? [] as $group => $data) {
                foreach ($data['rows'] as $index => $row) {
                    if ($row['canConfigure']) {
                        $activity[$group]['rows'][$index]['configureUrl'] = $this->products->url('index', [
                            OrderAddressesPage::PARAM => 'configure',
                            OrderConfigurationPage::ACTIVITY_GROUP => $group,
                            OrderConfigurationPage::ACTIVITY_ITEM => $row['id'],
                        ]);
                    }
                }
            }

            return $this->products->requestContext($quote) + [
                'grid' => $grid,
                'batchRevision' => $this->batch->revision($quote),
                'batchLimit' => OrderProductBatch::LIMIT,
                'items' => $items,
                'coupon' => $coupon,
                'giftCards' => $this->giftCards->prepare($quote, $priceGrid),
                'sku' => $sku,
                'currency' => $currencies,
                'activity' => $activity,
                'subtotal' => $format($priceGrid->getSubtotal()),
                'discount' => $quoteDiscount ? $format($quoteDiscount) : null,
                'addresses' => $this->products->url('index', [OrderAddressesPage::PARAM => 'addresses']),
            ];
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate Magento order product selection.', ['exception' => $error]);
            return null;
        } finally {
            $this->stores->setCurrentStore($previousStore);
        }
    }

    private function usesStockClass(object $block, string $class): bool
    {
        return in_array($block::class, [$class, $class . '\\Interceptor'], true);
    }
}
