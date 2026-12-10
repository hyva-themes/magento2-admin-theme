<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Backend\Model\Session\Quote as QuoteSession;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Serialize\Serializer\Serialize;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\ResourceModel\Quote as QuoteResource;

class OrderProductBatch
{
    public const LIMIT = 50;
    public const OPERATION = 'batch_add';
    public const ADDED = 'X-Hyva-Admin-Batch-Added';
    public const REVIEW = 'X-Hyva-Admin-Batch-Review';
    private const REVISION = 'hyva_admin_order_batch_revision';

    public function __construct(
        private readonly OrderQuoteProducts $context,
        private readonly QuoteSession $session,
        private readonly QuoteResource $quotes,
        private readonly Validator $formKey,
        private readonly JsonFactory $json,
        private readonly Serialize $serializer
    ) {
    }

    public function revision(Quote $quote): string
    {
        return $this->fingerprint($this->snapshot((int) $quote->getId()));
    }

    public function execute(Http $request, callable $proceed): mixed
    {
        $raw = $this->context->checkedPost($request);
        $rows = $raw['items'] ?? null;
        $revision = $raw['revision'] ?? null;
        if (!$raw || !$this->formKey->validate($request) || !is_string($revision) || !is_array($rows) || !$rows
            || count($rows) > self::LIMIT || ($raw['count'] ?? null) !== (string) count($rows)
            || array_diff(array_keys($raw), [OrderQuoteProducts::TOKEN, 'form_key', 'operation', 'revision', 'count', 'items'])
        ) {
            return $this->stale();
        }
        $id = (int) $this->session->getQuoteId();
        try {
            return $this->locked($id, function () use ($id, $request, $proceed, $revision, $raw, $rows) {
                $before = $this->snapshot($id);
                $quote = $this->context->getQuote();
                if (!$quote || (int) $quote->getId() !== $id || !hash_equals($this->fingerprint($before), $revision)) {
                    return $this->stale();
                }
                $items = $this->prepare($rows, $request->getFiles()->toArray(), $quote);
                $request->setPostValue(['form_key' => $raw['form_key'], 'reset_shipping' => '1', 'item' => $items]);
                try {
                    $result = $proceed();
                } finally {
                    $request->setPostValue($raw);
                }
                $after = $this->snapshot($id);
                if ($before !== $after) {
                    $this->session->setData(self::REVISION, bin2hex(random_bytes(16)));
                }
                if ($result instanceof Raw) {
                    $errors = [];
                    foreach ($quote->getAllVisibleItems() as $item) {
                        if ($item->getHasError()) {
                            $errors[(int) $item->getProductId()] = true;
                        }
                    }
                    [$added, $review] = $this->confirm($items, $before, $after, $errors);
                    $result->setHeader(self::ADDED, implode(',', $added), true);
                    $result->setHeader(self::REVIEW, implode(',', $review), true);
                }
                return $result;
            });
        } catch (InputException $error) {
            return $this->json->create()->setHttpResponseCode(422)->setData(['error' => $error->getMessage()]);
        }
    }

    /**
     * Runs the batch with the quote row locked, as Magento\Quote\Model\QuoteIdMutex does on Magento 2.4.7 and later
     * (Magento 2.4.6 has no quote-id mutex), so parallel batches for one draft order cannot interleave.
     */
    private function locked(int $id, callable $callback): mixed
    {
        $connection = $this->quotes->getConnection();
        $connection->beginTransaction();
        try {
            $connection->query($connection->select()->from($this->quotes->getMainTable(), 'entity_id')
                ->where('entity_id = ?', $id)->forUpdate(true));
            $result = $callback();
            $connection->commit();
            return $result;
        } catch (\Throwable $error) {
            $connection->rollBack();
            throw $error;
        }
    }

    private function prepare(array $rows, array $files, Quote $quote): array
    {
        $items = [];
        foreach ($rows as $id => $fields) {
            if (!preg_match('/\A[1-9][0-9]{0,9}\z/', (string) $id) || !is_array($fields)
                || array_diff(array_keys($fields), ['qty', 'mode', 'files', 'configuration'])
                || !$this->context->validQty($fields['qty'] ?? null)
            ) {
                throw new InputException(__('Review the selected products and enter positive quantities with up to four decimal places.'));
            }
            $mode = $fields['mode'] ?? null;
            $configuration = $fields['configuration'] ?? [];
            $fileNames = $fields['files'] ?? [];
            if (!in_array($mode, [null, 'configured'], true) || !is_array($configuration) || !is_array($fileNames)
                || !array_is_list($fileNames) || ($mode === null && (isset($fields['configuration']) || isset($fields['files'])))
            ) {
                throw new InputException(__('Open the product configuration again.'));
            }
            $uploads = [];
            foreach ($fileNames as $name) {
                $file = is_string($name) ? ($files['item_' . $id . '_' . $name] ?? null) : null;
                if (!is_array($file) || !preg_match('/\Aoptions_[1-9][0-9]{0,9}_file\z/', $name)) {
                    throw new InputException(__('Check the selected files and try again.'));
                }
                $uploads[$name] = $file;
                unset($files['item_' . $id . '_' . $name]);
            }
            $item = $this->context->addProductFields((int) $id, $quote, $fields['qty'], $mode ? $configuration : null, $uploads);
            if ($item === null) {
                throw new InputException(__('A selected product or configuration is unavailable. Review the selected products.'));
            }
            $items[$id] = $item;
        }
        if ($files) {
            throw new InputException(__('Check the selected files and try again.'));
        }
        return $items;
    }

    private function snapshot(int $id): array
    {
        $connection = $this->quotes->getConnection();
        return $connection->fetchAll($connection->select()->from($this->quotes->getTable('quote_item'), [
            'item_id', 'parent_item_id', 'product_id', 'qty', 'updated_at',
        ])->where('quote_id = ?', $id)->order('item_id'));
    }

    private function fingerprint(array $items): string
    {
        $state = [$this->context->token(), $items];
        $previous = $this->session->getData(self::REVISION);
        if ($previous !== null) {
            $state[] = $previous;
        }
        return hash('sha256', $this->serializer->serialize($state));
    }

    private function confirm(array $items, array $before, array $after, array $errors): array
    {
        $targets = $expected = [];
        foreach ($items as $id => $fields) {
            $targets[$id] = array_filter(
                array_map($this->units(...), $fields['super_group'] ?? [$id => $fields['qty']])
            );
            foreach ($targets[$id] as $product => $qty) {
                $expected[$product] = ($expected[$product] ?? 0) + $qty;
            }
        }
        $start = $this->quantities($before);
        $end = $this->quantities($after);
        $added = $review = [];
        foreach ($targets as $id => $products) {
            $complete = true;
            $changed = false;
            foreach ($products as $product => $qty) {
                $delta = ($end[$product] ?? 0) - ($start[$product] ?? 0);
                $complete = $complete && $delta === $expected[$product] && !isset($errors[$product]);
                $changed = $changed || $delta !== 0;
            }
            if ($complete) {
                $added[] = (int) $id;
            } elseif ($changed) {
                $review[] = (int) $id;
            }
        }
        return [$added, $review];
    }

    private function quantities(array $rows): array
    {
        $quantities = [];
        foreach ($rows as $row) {
            if ($row['parent_item_id'] === null) {
                $id = (int) $row['product_id'];
                $quantities[$id] = ($quantities[$id] ?? 0) + $this->units($row['qty']);
            }
        }
        return $quantities;
    }

    private function units(float|string $qty): int
    {
        return (int) round((float) $qty * 10000);
    }

    private function stale(): Json
    {
        return $this->json->create()->setHttpResponseCode(409)->setData([
            'error' => (string) __('The order draft or selection changed. Review the current products before trying again.'),
        ]);
    }
}
