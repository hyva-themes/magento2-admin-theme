<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Sales\OrderFileOptions;
use Magento\Catalog\Helper\Product as ProductHelper;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\ObjectManagerInterface;
use Magento\Quote\Model\Quote\Item as QuoteItem;
use Magento\Quote\Model\ResourceModel\Quote;
use Magento\Sales\Model\AdminOrder\Create;
use Magento\Wishlist\Model\ResourceModel\Item;

class OrderConfiguredWishlistTransfer
{
    private ?array $source = null;

    public function __construct(
        private readonly Quote $quotes,
        private readonly ObjectManagerInterface $objects,
        private readonly ProductHelper $products,
        private readonly OrderFileOptions $files
    ) {
    }

    public function protect(array $source, callable $proceed): mixed
    {
        $previous = $this->source;
        $this->source = $source;
        try {
            return $proceed();
        } finally {
            $this->source = $previous;
        }
    }

    public function aroundAddProduct(Create $order, callable $proceed, mixed $product, mixed $configuration = 1): mixed
    {
        if (!$this->source || !is_numeric($product) || (int) $product !== $this->source['productId']) {
            return $proceed($product, $configuration);
        }
        $quote = $order->getQuote();
        if ((int) $quote->getId() !== $this->source['quoteId']) {
            throw new LocalizedException(__('The order draft changed. Return to Products and try again.'));
        }

        $quantities = [];
        foreach ($quote->getAllItems() as $item) {
            $quantities[spl_object_id($item)] = (float) $item->getQty();
        }
        $kept = array_filter(
            $this->source['files'] ?? [],
            static fn ($id): bool => ($configuration[OrderFileOptions::inputName((int) $id) . '_action'] ?? null) === 'save_old',
            ARRAY_FILTER_USE_KEY
        );
        if ($kept) {
            $configuration = $this->products->addParamsToBuyRequest($configuration, [
                'current_config' => ['options' => array_map($this->files->savedFile(...), $kept)],
            ])->getData();
        }
        $this->source['adding'] = true;
        $result = $proceed($product, $configuration);
        $changed = array_filter($quote->getAllItems(), static fn (QuoteItem $item): bool =>
            (float) $item->getQty() > ($quantities[spl_object_id($item)] ?? 0.0));
        if (!$changed || array_filter($changed, static fn (QuoteItem $item): bool => (bool) $item->getHasError())
            || (isset($this->source['groupedQuantities'])
                && !$this->matchesGroupedQuantities($changed, $quantities, $this->source['groupedQuantities']))) {
            throw new LocalizedException(__('Magento rejected this product or quantity. The wish-list item was kept.'));
        }
        if ($kept && !array_filter($changed, fn (QuoteItem $item): bool => $this->hasSavedFiles($item, $kept))) {
            throw new LocalizedException(__('Magento could not keep the attachment. The wish-list item was kept.'));
        }
        $this->source['changed'] = $changed;
        return $result;
    }

    private function hasSavedFiles(QuoteItem $item, array $files): bool
    {
        foreach ($files as $id => $saved) {
            $option = $item->getOptionByCode('option_' . $id);
            if (!$option || $this->files->savedFile($option->getValue()) !== $this->files->savedFile($saved)) {
                return false;
            }
        }
        return true;
    }

    private function matchesGroupedQuantities(array $changed, array $previous, array $expected): bool
    {
        $added = [];
        foreach ($changed as $item) {
            if ($item->getParentItem() || $item->getParentItemId()) {
                return false;
            }
            $id = (int) $item->getProductId();
            $added[$id] = ($added[$id] ?? 0.0) + (float) $item->getQty() - ($previous[spl_object_id($item)] ?? 0.0);
        }
        ksort($added);
        ksort($expected);
        return array_map(static fn (float $qty): float => round($qty, 4), $added) === $expected;
    }

    public function aroundSaveQuote(Create $order, callable $proceed): mixed
    {
        if (empty($this->source['changed'])) {
            if (!empty($this->source['adding'])) {
                throw new LocalizedException(__('Magento rejected this product or quantity. The wish-list item was kept.'));
            }
            return $proceed();
        }

        $source = $this->source;
        $this->source = null;
        $quote = $order->getQuote();
        $connection = $this->quotes->getConnection();
        if ($connection !== $this->wishlistItems()->getConnection()) {
            throw new LocalizedException(__('Use the original order editor to transfer this wish-list item.'));
        }
        if ((int) $quote->getId() !== $source['quoteId'] || $quote->getIsActive() || !$quote->getCustomerId()) {
            throw new LocalizedException(__('The order draft changed. Return to Products and try again.'));
        }

        $level = $connection->getTransactionLevel();
        $this->quotes->beginTransaction();
        try {
            $select = $connection->select()
                ->from(['item' => $this->wishlistItems()->getMainTable()], ['wishlist_item_id', 'qty'])
                ->joinInner(['owner' => $this->wishlistItems()->getTable('wishlist')], 'owner.wishlist_id = item.wishlist_id', [])
                ->where('item.wishlist_item_id = ?', $source['itemId'])
                ->where('item.wishlist_id = ?', $source['wishlistId'])
                ->where('item.product_id = ?', $source['productId'])
                ->where('owner.customer_id = ?', (int) $quote->getCustomerId())
                ->where('item.store_id IN (?)', $quote->getStore()->getWebsite()->getStoreIds())
                ->forUpdate();
            $item = $connection->fetchRow($select);
            if (!$item || (!empty($source['fileSourceOptions']) && (float) $item['qty'] !== $source['sourceQuantity'])) {
                throw new LocalizedException(__('The wish-list item changed. Return to Products and try again.'));
            }
            if (!empty($source['fileSourceOptions'])) {
                $options = $source['fileSourceOptions'];
                $stored = $connection->fetchPairs($connection->select()
                    ->from($this->wishlistItems()->getTable('wishlist_item_option'), ['code', 'value'])
                    ->where('wishlist_item_id = ?', $source['itemId'])
                    ->forUpdate());
                if (count($options) !== count($stored) || array_diff_assoc($options, $stored)) {
                    throw new LocalizedException(__('The wish-list attachment changed. Open the configuration again.'));
                }
            }
            $result = $proceed();
            foreach ($source['changed'] as $item) {
                if (!$item->getId() || $item->isDeleted() || $item->getHasError()) {
                    throw new LocalizedException(__('Magento rejected this product or quantity. The wish-list item was kept.'));
                }
            }
            $order->removeItem($source['itemId'], 'wishlist');
            $this->quotes->commit();
            return $result;
        } catch (\Throwable $error) {
            if ($connection->getTransactionLevel() > $level) {
                $this->quotes->rollBack();
            }
            throw $error;
        }
    }

    /**
     * Magento_Wishlist is often removed with a composer replace, so its resource is built only for a wish-list item.
     */
    private function wishlistItems(): Item
    {
        return $this->objects->get(Item::class);
    }
}
