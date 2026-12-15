<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Plugin\OrderQuoteConfigurationResult;
use Magento\Backend\Model\Session\Quote as QuoteSession;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\InputException;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Serialize\Serializer\Serialize;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;
use Magento\Quote\Model\ResourceModel\Quote as QuoteResource;
use Magento\Sales\Block\Adminhtml\Order\Create\Sidebar\Wishlist as WishlistSidebar;
use Magento\Sales\Model\AdminOrder\Create;
use Magento\Wishlist\Model\ResourceModel\Item as WishlistResource;
use Psr\Log\LoggerInterface;

class OrderCustomerActivityReturn
{
    public const OPERATION = 'customer_activity_return';

    private const BINDINGS = 'hyva_admin_activity_transfers';
    private const ADDS = ['add_cart_item' => 'cart', 'add_wishlist_item' => 'wishlist'];
    private const ITEM_FIELDS = [
        'item_id', 'quote_id', 'parent_item_id', 'product_id', 'store_id', 'product_type',
        'sku', 'qty', 'custom_price', 'original_custom_price', 'no_discount', 'gift_message_id',
    ];

    private int|string|null $repeating = null;

    public function __construct(
        private readonly OrderQuoteProducts $context,
        private readonly QuoteSession $session,
        private readonly AuthorizationInterface $authorization,
        private readonly QuoteResource $quotes,
        private readonly ObjectManagerInterface $objects,
        private readonly OrderCustomerActivityReturnJournal $journal,
        private readonly OrderQuoteConfigurationResult $configurationResult,
        private readonly LoggerInterface $logger,
        private readonly Serialize $serializer
    ) {
    }

    public function choices(Quote $quote): array
    {
        $choices = [];
        foreach ($this->matched($quote) as $match) {
            $group = $match['group'];
            $choices[$match['draftId']][] = [
                'label' => (string) ($group === 'cart' ? __('Shopping Cart') : __('Wish List')),
                'transfer' => $match['generation'] ?? null,
                'qty' => $match['units'] / 10000,
                'remaining' => $match['remaining'] / 10000,
            ];
        }
        return $choices;
    }

    public function prepareMutation(Http $request): ?array
    {
        $raw = $this->context->checkedPost($request);
        $id = $raw['item_id'] ?? null;
        $transfer = $raw['transfer'] ?? null;
        if (($raw['operation'] ?? null) !== self::OPERATION
            || array_diff(array_keys($raw), [OrderQuoteProducts::TOKEN, 'form_key', 'operation', 'item_id', 'transfer'])
            || !is_string($id) || !preg_match('/\A[1-9][0-9]{0,9}\z/', $id)
            || ($transfer !== null && (!is_string($transfer) || !preg_match('/\A[0-9a-f]{32}\z/', $transfer)))
            || $request->getFiles()->toArray() || !($quote = $this->context->getQuote())
        ) {
            return null;
        }
        $draftId = (int) $id;
        $key = $transfer ?? $draftId;
        $match = $this->matched($quote, $draftId)[$key] ?? null;
        return $match ? [
            'key' => $key,
            'draftId' => $draftId,
            'post' => $this->returnPost($quote, $match, $raw['form_key']),
        ] : null;
    }

    private function returnPost(Quote $quote, array $match, string $formKey): array
    {
        $id = $match['draftId'];
        $post = ['form_key' => $formKey, 'reset_shipping' => '1'];
        if (!$match['remaining']) {
            return $post + ['remove_item' => (string) $id, 'from' => 'quote'];
        }
        $item = $quote->getItemById($id);
        if (!$item instanceof Item || $item->isDeleted() || $item->getHasError()) {
            throw $this->changed();
        }
        $qty = number_format($match['remaining'] / 10000, 4, '.', '');
        return $post + ['update_items' => '1', 'item' => [$id => $this->context->quantityFields($item, $qty)]];
    }

    public function trackAdd(array $payload, callable $proceed): mixed
    {
        $before = null;
        try {
            $before = $this->snapshotSidebarAdd($payload);
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot observe the customer activity source before adding it.', ['exception' => $error]);
        }

        if (!$before) {
            return $proceed();
        }
        [$quote, $group, $id, $source, $draft, $repeat] = $before;
        if ($repeat) {
            return $this->repeatAdd($quote, $source, $repeat, $proceed);
        }

        $result = $proceed();
        try {
            $this->bind($quote, $group, $id, $source, $draft);
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot bind the added draft item to customer activity.', ['exception' => $error]);
        }
        return $result;
    }

    private function repeatAdd(Quote $quote, array $source, array $repeat, callable $proceed): mixed
    {
        [$key, $previous] = $repeat;
        $group = $previous['group'];
        $sourceId = $previous['sourceId'];
        $draftId = $previous['draftId'];
        $db = $this->quotes->getConnection();
        if ($db->getTransactionLevel() !== 0) {
            throw $this->changed();
        }

        $this->quotes->beginTransaction();
        try {
            $before = $this->draftRows($quote, null, true);
            $match = $this->matched($quote, $draftId, true)[$key] ?? null;
            if ($match !== $previous || $match['bytes'] !== $source['bytes']) {
                throw $this->changed();
            }

            $this->repeating = $key;
            try {
                $result = $proceed();
            } finally {
                $this->repeating = null;
            }

            $added = $this->addedLine($quote, $group, $sourceId, $source, $before, true);
            if ($db->getTransactionLevel() !== 1 || !$added || $added[0] !== $draftId) {
                throw new InputException(__('Magento could not verify the added quantity. The earlier transfer was kept.'));
            }

            $generation = $this->journal->newGeneration();
            $bindings = $this->bindings($quote);
            $next = array_replace($bindings[$key], [
                'draftId' => $draftId, 'generation' => $generation,
                'originGeneration' => $previous['originGeneration'] ?? $previous['generation'] ?? '',
                'units' => $previous['units'] + $this->units($source['qty']),
                'configuration' => $previous['configuration'],
            ]);
            unset($next['line']);
            $this->journal->advance($quote, $previous, $next);
            $this->quotes->commit();
        } catch (\Throwable $error) {
            while ($db->getTransactionLevel() > 0) {
                $this->quotes->rollBack();
            }
            throw $error;
        }

        unset($bindings[$key]);
        $bindings[$generation] = $next;
        $this->saveBindings($quote, $bindings);
        return $result;
    }

    public function completeReturn(array $request, callable $proceed): mixed
    {
        $id = $request['draftId'];
        $key = $request['key'];
        $post = $request['post'];
        $quote = $this->context->getQuote();
        $db = $this->quotes->getConnection();
        if (!$quote || $db->getTransactionLevel() !== 0) {
            throw $this->changed();
        }

        $this->quotes->beginTransaction();
        try {
            $match = $this->matched($quote, $id, true)[$key] ?? null;
            if (!$match || $this->returnPost($quote, $match, $post['form_key']) !== $post) {
                throw $this->changed();
            }
            $result = $proceed();
            if ($db->getTransactionLevel() !== 1 || !$this->returnedQtyMatches($quote, $match)) {
                throw new InputException(__('Magento could not save the remaining draft quantity. The transfer was kept.'));
            }
            $group = $match['group'];
            $sourceId = $match['sourceId'];
            $source = $this->sources($quote, $group, [$sourceId], true)[$sourceId] ?? null;
            if (!$source || $source['bytes'] !== $match['bytes'] || !$this->marked($group, $sourceId)) {
                throw $this->changed();
            }
            $this->journal->record($quote, $group, $sourceId, $id, $match['generation'] ?? null, $match['originGeneration'] ?? null);
            $this->quotes->commit();
        } catch (\Throwable $error) {
            while ($db->getTransactionLevel() > 0) {
                $this->quotes->rollBack();
            }
            throw $error;
        }

        $markers = $this->session->getTransferredItems();
        unset($markers[$group][$sourceId]);
        $this->session->setTransferredItems($markers);
        $bindings = $this->bindings($quote);
        unset($bindings[$key]);
        $this->saveBindings($quote, $bindings);
        return $result;
    }

    public function trackConfiguration(array $payload, callable $proceed): mixed
    {
        if (!$this->hasTrackedDraft() || !($quote = $this->context->getQuote(false)) || !$this->owns($quote)) {
            return $proceed();
        }

        $draftId = (int) array_key_first($payload['item']);
        $db = $this->quotes->getConnection();
        if ($db->getTransactionLevel() !== 0) {
            throw $this->changed();
        }

        $this->quotes->beginTransaction();
        try {
            $before = $this->draftRows($quote, null, true);
            $matches = $this->matched($quote, null, true);
            if ($matches) {
                if (!isset($before[$draftId])) {
                    throw $this->changed();
                }

                [$result, $item, $removed] = $this->configurationResult->capture($quote, $draftId, $proceed);
                if ($db->getTransactionLevel() !== 1 || !$this->owns($quote)) {
                    throw $this->changed();
                }
                if ($item === null) {
                    $this->quotes->rollBack();
                    return $result;
                }

                $after = $this->draftRows($quote, null, true);
                $units = $this->units((float) $payload['item'][$draftId]['qty']);
                $survivor = $this->configurationSurvivor($item, $draftId, $units, $before, $after, $removed);
                $this->settleConfiguration($quote, $draftId, $units, $survivor, $before, $after, $matches);
            }
            $this->quotes->commit();
        } catch (\Throwable $error) {
            while ($db->getTransactionLevel() > 0) {
                $this->quotes->rollBack();
            }
            throw $error;
        }

        if (!$matches) {
            return $proceed();
        }
        $this->recover($quote);
        return $result;
    }

    private function configurationSurvivor(
        Item $item,
        int $draftId,
        int $units,
        array $before,
        array $after,
        array $removed
    ): ?int {
        $id = (int) $item->getId();
        $product = $before[$draftId]['product'];
        $deleted = array_diff_key($before, $after);
        if ($item->isDeleted() || $item->getHasError() || $item->getParentItemId()
            || ($after[$id]['product'] ?? null) !== $product || ($id !== $draftId && !isset($deleted[$draftId]))
            || count($deleted) > 2 || array_diff_key($deleted, $removed) || array_diff_key($removed, $deleted)
        ) {
            return null;
        }
        foreach ($item->getChildren() as $child) {
            if ($child->getHasError()) {
                return null;
            }
        }

        // The stock edit can fold a matching line into the item returned by Quote::updateItem().
        $joined = array_diff_key($deleted, [$draftId => true]);
        if ($id !== $draftId && isset($before[$id])) {
            $joined[$id] = $before[$id];
        }
        foreach ($joined as $line) {
            if ($line['product'] !== $product) {
                return null;
            }
            $units += $line['units'];
        }
        if ($after[$id]['units'] !== $units || $this->units((float) $item->getQty()) !== $units) {
            return null;
        }
        foreach (array_diff_key($after, [$id => true]) as $otherId => $line) {
            if ($line['fingerprint'] !== ($before[$otherId]['fingerprint'] ?? null)) {
                return null;
            }
        }

        return $id;
    }

    private function settleConfiguration(
        Quote $quote,
        int $draftId,
        int $units,
        ?int $survivor,
        array $before,
        array $after,
        array $matches
    ): void {
        $unverified = [];
        foreach (array_diff_key($this->bindings($quote), $matches) as $key => $binding) {
            $unverified[$binding['draftId'] ?? $key] = true;
        }
        $ownUnits = 0;
        foreach ($matches as $match) {
            if ($match['draftId'] === $draftId) {
                $ownUnits += $match['units'];
            }
        }
        foreach ($matches as $match) {
            $id = $match['draftId'];
            $changed = $before[$id]['fingerprint'] !== ($after[$id]['fingerprint'] ?? null);
            if (!$changed) {
                continue;
            }

            $group = $match['group'];
            $sourceId = $match['sourceId'];
            $source = $this->sources($quote, $group, [$sourceId], true)[$sourceId] ?? null;
            if ($survivor && !isset($unverified[$id])
                && ($id === $draftId ? $units >= $ownUnits : ($id === $survivor || !isset($after[$id])))
                && $this->marked($group, $sourceId) && ($source['bytes'] ?? null) === $match['bytes']
            ) {
                $this->journal->relocate($quote, $match, $survivor, $after[$survivor]['configuration']);
            } else {
                $this->journal->invalidate($quote, $match);
            }
        }
    }

    private function returnedQtyMatches(Quote $quote, array $match): bool
    {
        $id = $match['draftId'];
        $db = $this->quotes->getConnection();
        if (!$match['remaining']) {
            $select = $db->select()->from($this->quotes->getTable('quote_item'), 'item_id')->where('item_id = ?', $id);
            return !$db->fetchOne($select);
        }
        $item = $quote->getItemById($id);
        $line = $this->draftRows($quote, $id, true)[$id] ?? null;
        return $item instanceof Item && !$item->isDeleted() && !$item->getHasError()
            && !array_filter($item->getChildren(), static fn (Item $child): bool => (bool) $child->getHasError())
            && ($line['units'] ?? null) === $match['remaining'] && $line['configuration'] === $match['configuration'];
    }

    public function beforeApplySidebarData(Create $order, mixed $data): void
    {
        if ($this->hasTrackedDraft() && is_array($data) && array_intersect_key($data, self::ADDS)) {
            $quote = $order->getQuote();
            $this->recover($quote);
            $bindings = $this->bindings($quote);
            foreach ($bindings as $key => &$binding) {
                $action = array_search($binding['group'], self::ADDS, true);
                if ($key !== $this->repeating && isset($data[$action][$binding['sourceId']])) {
                    $binding['ambiguous'] = true;
                }
            }
            unset($binding);
            $this->saveBindings($quote, $bindings);
        }
    }

    public function beforeMoveQuoteItem(Create $order, mixed $item, mixed $destination): void
    {
        if ($this->hasTrackedDraft() && is_string($destination)
            && in_array(explode('_', $destination, 2)[0], self::ADDS, true)
        ) {
            $this->recover($order->getQuote());
        }
    }

    public function beforeCreateOrder(Create $order): void
    {
        if ($this->hasTrackedDraft()) {
            $this->recover($order->getQuote());
        }
    }

    public function beforeGetItemCollection(WishlistSidebar $block): void
    {
        if ($this->hasTrackedDraft()) {
            $this->recover($block->getQuote());
        }
    }

    public function recover(Quote $quote): void
    {
        if (!$this->sameDraft($quote) || !($bindings = $this->bindings($quote))) {
            return;
        }
        $pending = array_filter($bindings, fn (array $binding): bool => $this->marked($binding['group'], $binding['sourceId']));
        ['completed' => $completed, 'advanced' => $advanced, 'invalidated' => $invalidated] = $this->journal->reconcile($quote, $pending);
        if (!$completed && !$advanced && !$invalidated && $pending === $bindings) {
            return;
        }

        $markers = $this->session->getTransferredItems();
        foreach (array_keys($completed) as $id) {
            $binding = $pending[$id];
            unset($markers[$binding['group']][$binding['sourceId']], $pending[$id]);
        }
        if ($completed) {
            $this->session->setTransferredItems($markers);
        }
        $pending = array_diff_key($pending, $invalidated);
        foreach ($advanced as $key => $next) {
            unset($pending[$key]);
            $pending[$next['generation']] = $next;
        }
        $this->saveBindings($quote, $pending);
    }

    private function snapshotSidebarAdd(array $payload): ?array
    {
        $sidebar = $payload['sidebar'] ?? [];
        $action = array_key_first($sidebar);
        $group = self::ADDS[$action] ?? null;
        $items = $sidebar[$action] ?? [];
        $id = (int) array_key_first($items);
        if (!$group || count($sidebar) !== 1 || count($items) !== 1 || !$id
            || !($quote = $this->context->getQuote()) || !$this->owns($quote)
        ) {
            return null;
        }
        $this->recover($quote);
        if (!($source = $this->sources($quote, $group, [$id])[$id] ?? null)
            || (float) $items[$id] !== $source['qty']
        ) {
            return null;
        }

        $repeat = null;
        if ($this->marked($group, $id)) {
            $matched = $group === 'cart' ? array_filter($this->matched($quote), static fn (array $match): bool =>
                $match['group'] === 'cart' && $match['sourceId'] === $id) : [];
            if (count($matched) !== 1) {
                return null;
            }
            $key = array_key_first($matched);
            $repeat = [$key, $matched[$key]];
        }
        return [$quote, $group, $id, $source, $repeat ? [] : $this->draftRows($quote), $repeat];
    }

    private function bind(Quote $quote, string $group, int $id, array $source, array $before): void
    {
        if ($this->quotes->getConnection()->getTransactionLevel()
            || !($added = $this->addedLine($quote, $group, $id, $source, $before))
        ) {
            return;
        }
        [$draftId, $line] = $added;
        $previous = $before[$draftId] ?? null;
        $bindings = $this->bindings($quote);
        // Active sessions may still have receipts created before merged lines were supported.
        if (isset($bindings[$draftId]['line']) && $previous && $bindings[$draftId]['line'] === $previous['fingerprint']) {
            $bindings[$draftId] += ['draftId' => $draftId, 'units' => $previous['units'], 'configuration' => $previous['configuration']];
        }
        $generation = $this->journal->newGeneration();
        $bindings[$generation] = [
            'draftId' => $draftId, 'group' => $group, 'sourceId' => $id, 'source' => $source['fingerprint'],
            'generation' => $generation, 'units' => $this->units($source['qty']), 'configuration' => $line['configuration'],
        ];
        $this->saveBindings($quote, $bindings);
    }

    private function addedLine(Quote $quote, string $group, int $id, array $source, array $before, bool $lock = false): ?array
    {
        if (!$this->owns($quote) || !$this->marked($group, $id)) {
            return null;
        }
        $after = $this->draftRows($quote);
        $changed = array_filter($after, static fn (array $line, int $id): bool =>
            ($before[$id]['fingerprint'] ?? null) !== $line['fingerprint'], ARRAY_FILTER_USE_BOTH);
        if (count($changed) !== 1 || array_diff_key($before, $after)) {
            return null;
        }

        $draftId = array_key_first($changed);
        $line = $changed[$draftId];
        $previous = $before[$draftId] ?? null;
        $units = $this->units($source['qty']);
        $item = $quote->getItemById($draftId);
        $currentSource = $this->sources($quote, $group, [$id], $lock)[$id] ?? null;
        if (!$item || $item->isDeleted() || $item->getHasError() || $line['product'] !== $source['product']
            || !$units || $line['units'] - ($previous['units'] ?? 0) !== $units
            || ($previous && $previous['configuration'] !== $line['configuration'])
            || ($currentSource['fingerprint'] ?? null) !== $source['fingerprint']
        ) {
            return null;
        }
        foreach ($item->getChildren() as $child) {
            if ($child->getHasError()) {
                return null;
            }
        }

        return [$draftId, $line];
    }

    private function matched(Quote $quote, ?int $only = null, bool $lock = false): array
    {
        if (!$this->owns($quote)) {
            return [];
        }
        $this->recover($quote);
        $bindings = $this->bindings($quote);
        if ($only !== null) {
            $bindings = array_filter($bindings, static fn (array $binding, int|string $key): bool =>
                ($binding['draftId'] ?? $key) === $only, ARRAY_FILTER_USE_BOTH);
        }
        if (!$bindings) {
            return [];
        }

        $draft = $this->draftRows($quote, $only, $lock);
        $ids = [];
        $totals = [];
        $invalid = [];
        foreach ($bindings as $key => $binding) {
            $id = $binding['draftId'] ?? $key;
            $group = $binding['group'];
            $sourceId = $binding['sourceId'];
            $line = $draft[$id] ?? null;
            if (!$line || !$this->marked($group, $sourceId)) {
                unset($bindings[$key]);
                continue;
            }
            $configured = isset($binding['units']);
            $units = $binding['units'] ?? $line['units'];
            if (!empty($binding['ambiguous']) || !$units || ($configured
                    ? $line['configuration'] !== $binding['configuration']
                    : $line['fingerprint'] !== $binding['line'])
            ) {
                $invalid[$id] = true;
                unset($bindings[$key]);
                continue;
            }
            $totals[$id] = ($totals[$id] ?? 0) + $units;
            $bindings[$key]['draftId'] = $id;
            $bindings[$key]['units'] = $units;
            $bindings[$key]['configuration'] = $line['configuration'];
            $bindings[$key]['remaining'] = $line['units'] - $units;
            $ids[$group][] = $sourceId;
        }
        $sources = [];
        foreach ($ids as $group => $sourceIds) {
            $sources[$group] = $this->sources($quote, $group, $sourceIds, $lock);
        }
        foreach ($bindings as $key => $binding) {
            $id = $binding['draftId'];
            $source = $sources[$binding['group']][$binding['sourceId']] ?? null;
            if (isset($invalid[$id]) || $draft[$id]['units'] < $totals[$id]
                || ($source['fingerprint'] ?? null) !== $binding['source']
            ) {
                unset($bindings[$key]);
                continue;
            }
            $bindings[$key]['bytes'] = $source['bytes'];
        }

        return $bindings;
    }

    private function draftRows(Quote $quote, ?int $id = null, bool $lock = false): array
    {
        $db = $this->quotes->getConnection();
        $select = $db->select()->from(['item' => $this->quotes->getTable('quote_item')])
            ->joinInner(['draft' => $this->quotes->getMainTable()], 'draft.entity_id = item.quote_id', [])
            ->where('draft.entity_id = ?', (int) $quote->getId())->where('draft.is_active = ?', 0)
            ->where('draft.customer_id = ?', (int) $quote->getCustomerId())->where('draft.store_id = ?', (int) $quote->getStoreId())
            ->where('item.parent_item_id IS NULL');
        if ($id !== null) {
            $select->where('item.item_id = ?', $id);
        }
        return $this->quoteRows($db, $select, $lock);
    }

    private function sources(Quote $quote, string $group, array $ids, bool $lock = false): array
    {
        $db = $this->quotes->getConnection();
        if ($group === 'cart') {
            $select = $db->select()->from(['item' => $this->quotes->getTable('quote_item')])
                ->joinInner(['cart' => $this->quotes->getMainTable()], 'cart.entity_id = item.quote_id', [])
                ->where('cart.entity_id <> ?', (int) $quote->getId())->where('cart.is_active = ?', 1)
                ->where('cart.customer_id = ?', (int) $quote->getCustomerId())->where('cart.store_id = ?', (int) $quote->getStoreId())
                ->where('item.parent_item_id IS NULL')->where('item.item_id IN (?)', $ids);
            return $this->quoteRows($db, $select, $lock);
        }

        if ($group !== 'wishlist' || $db !== $this->wishlists()->getConnection()) {
            return [];
        }
        $select = $db->select()->from(['item' => $this->wishlists()->getMainTable()])
            ->joinInner(['owner' => $this->wishlists()->getTable('wishlist')], 'owner.wishlist_id = item.wishlist_id', [])
            ->where('owner.customer_id = ?', (int) $quote->getCustomerId())
            ->where('item.store_id IN (?)', $quote->getStore()->getWebsite()->getStoreIds())
            ->where('item.wishlist_item_id IN (?)', $ids)->order('item.wishlist_item_id')->forUpdate($lock);
        $rows = $db->fetchAll($select);
        $options = $this->options(
            $db,
            $this->wishlists()->getTable('wishlist_item_option'),
            'wishlist_item_id',
            array_column($rows, 'wishlist_item_id'),
            $lock
        );
        $source = [];
        foreach ($rows as $row) {
            $id = (int) $row['wishlist_item_id'];
            $bytes = $this->fingerprint([$row, $options[$id] ?? []]);
            $source[$id] = ['qty' => (float) $row['qty'], 'product' => (int) $row['product_id'], 'fingerprint' => $bytes, 'bytes' => $bytes];
        }
        return $source;
    }

    private function quoteRows(AdapterInterface $db, Select $select, bool $lock): array
    {
        $parents = $db->fetchAll($select->order('item.item_id')->forUpdate($lock));
        if (!$parents) {
            return [];
        }
        $children = $db->fetchAll($db->select()->from($this->quotes->getTable('quote_item'))
            ->where('parent_item_id IN (?)', array_column($parents, 'item_id'))->order('item_id')->forUpdate($lock));
        $options = $this->options(
            $db,
            $this->quotes->getTable('quote_item_option'),
            'item_id',
            array_column(array_merge($parents, $children), 'item_id'),
            $lock
        );
        $rows = [];
        foreach (array_merge($parents, $children) as $row) {
            $rows[(int) ($row['parent_item_id'] ?: $row['item_id'])][] = [$row, $options[$row['item_id']] ?? []];
        }
        $items = [];
        $fields = array_fill_keys(self::ITEM_FIELDS, true);
        foreach ($parents as $parent) {
            $id = (int) $parent['item_id'];
            $semantic = array_map(static fn (array $node): array => [array_intersect_key($node[0], $fields), $node[1]], $rows[$id]);
            $configuration = $semantic;
            unset($configuration[0][0]['qty']);
            foreach ($configuration as &$node) {
                $node[1] = array_values(array_filter($node[1], static fn (array $option): bool => $option['code'] !== 'info_buyRequest'));
            }
            unset($node);
            $items[$id] = [
                'qty' => (float) $parent['qty'], 'product' => (int) $parent['product_id'],
                'units' => $this->units((float) $parent['qty']), 'configuration' => $this->fingerprint($configuration),
                'fingerprint' => $this->fingerprint($semantic), 'bytes' => $this->fingerprint($rows[$id]),
            ];
        }
        return $items;
    }

    private function options(AdapterInterface $db, string $table, string $field, array $ids, bool $lock): array
    {
        $options = [];
        if ($ids) {
            $select = $db->select()->from($table)->where($field . ' IN (?)', $ids)->order('option_id')->forUpdate($lock);
            foreach ($db->fetchAll($select) as $row) {
                $options[(int) $row[$field]][] = $row;
            }
        }
        return $options;
    }

    private function fingerprint(array $rows): string
    {
        return hash('sha256', $this->serializer->serialize($rows));
    }

    private function units(float $qty): int
    {
        return (int) round($qty * 10000);
    }

    private function owns(Quote $quote): bool
    {
        return $this->authorization->isAllowed('Magento_Customer::customer') && $this->context->available()
            && $this->sameDraft($quote);
    }

    private function hasTrackedDraft(): bool
    {
        return $this->session->getQuoteId() && !empty($this->session->getData(self::BINDINGS)['items']);
    }

    private function sameDraft(Quote $quote): bool
    {
        return $quote->getId() && !$quote->getIsActive() && $quote->getCustomerId()
            && (int) $quote->getId() === (int) $this->session->getQuoteId()
            && (int) $quote->getCustomerId() === (int) $this->session->getCustomerId()
            && (int) $quote->getStoreId() === (int) $this->session->getStoreId();
    }

    private function scope(Quote $quote): array
    {
        return [(int) $quote->getId(), (int) $quote->getCustomerId(), (int) $quote->getStoreId(),
            (int) $this->session->getOrderId(), (int) $this->session->getReordered()];
    }

    private function bindings(Quote $quote): array
    {
        $stored = $this->session->getData(self::BINDINGS);
        return ($stored['scope'] ?? null) === $this->scope($quote) ? $stored['items'] : [];
    }

    private function saveBindings(Quote $quote, array $bindings): void
    {
        $this->session->setData(self::BINDINGS, ['scope' => $this->scope($quote), 'items' => $bindings]);
    }

    private function marked(string $group, int $id): bool
    {
        return (string) ($this->session->getTransferredItems()[$group][$id] ?? '') === (string) $id;
    }

    private function changed(): InputException
    {
        return new InputException(__('The draft item or its source changed. Reload Products before trying again.'));
    }

    /**
     * Magento_Wishlist is often removed with a composer replace, so its resource is built only for a wish-list item.
     */
    private function wishlists(): WishlistResource
    {
        return $this->objects->get(WishlistResource::class);
    }
}
