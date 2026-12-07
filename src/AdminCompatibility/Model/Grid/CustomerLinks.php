<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\AuthorizationInterface;

/**
 * Links the customer's name or email in a native grid to the customer, for admins who may manage customers.
 *
 * A text column is the customer by its key: customer_name, customer_email and the like always; the generic
 * firstname, lastname, email and nickname too, since they only link when the row carries a customer id. A bill-to
 * or ship-to name links only when it is the customer's own name, so an order sent to someone else keeps the
 * recipient as plain text. The id is the row's customer_id or, where a listing only has the order (invoices,
 * shipments, credit memos), the order's customer, read for the whole page in one query. Guests stay plain text.
 *
 * Other columns are declared with the `columns` argument: listing (UI component namespace, or a legacy grid's id)
 * => column => the row field holding the customer id, or false to leave a conventional column alone.
 */
class CustomerLinks
{
    /** The row key holding column => customer URL; text cells read it. */
    public const ROW_KEY = '_customer_links';

    /** Raw fields a legacy grid keeps beside its rendered cells, so its rows can be identified the same way. */
    public const SOURCE_FIELDS = ['customer_id', 'order_id', 'customer_name', 'customer_firstname', 'customer_lastname'];

    private const RESOURCE = 'Magento_Customer::manage';
    private const ID_FIELD = 'customer_id';
    private const CUSTOMER_COLUMNS = ['customer', 'customer_name', 'customer_email', 'customer_firstname', 'customer_lastname'];
    private const IDENTIFIED_COLUMNS = ['firstname', 'lastname', 'email', 'nickname'];
    private const ADDRESS_NAMES = ['billing_name', 'shipping_name'];

    private ?bool $allowed = null;

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $url,
        private readonly ResourceConnection $resources,
        private readonly Http $request,
        private readonly array $columns = []
    ) {
    }

    /**
     * @param array<string, array> $columns The translated columns, by key.
     * @param array<int, array> $items The rows as rendered.
     * @param array<int, array> $sources Raw fields per row (SOURCE_FIELDS) for rows that only hold rendered cells.
     * @return array<int, array> The rows, with ROW_KEY on those that link to a customer.
     */
    public function apply(string $listing, array $columns, array $items, array $sources = []): array
    {
        if (!$items || !$this->isAllowed() || $this->onCustomerPage()) {
            return $items;
        }
        $targets = $this->targets($listing, $columns);
        if (!$targets) {
            return $items;
        }
        $orders = $this->orderCustomers($items, $sources, $targets);
        $urls = [];
        foreach ($items as $index => &$item) {
            $data = $item + ($sources[$index] ?? []);
            $links = [];
            foreach ($targets as $key => $field) {
                $id = $data[$field] ?? null;
                if ($field === self::ID_FIELD && !array_key_exists($field, $data)) {
                    $id = $orders[(string) ($data['order_id'] ?? '')] ?? null;
                }
                if (!$this->isId($id) || (in_array($key, self::ADDRESS_NAMES, true) && !$this->isCustomerName($data, $key))) {
                    continue;
                }
                $links[$key] = $urls[(string) $id] ??= $this->url->getUrl('customer/index/edit', ['id' => (string) $id]);
            }
            if ($links) {
                $item[self::ROW_KEY] = $links;
            }
        }
        unset($item);

        return $items;
    }

    /**
     * The text columns that show the customer, with the field holding the customer id.
     *
     * @return array<string, string>
     */
    private function targets(string $listing, array $columns): array
    {
        $declared = (array) ($this->columns[$listing] ?? []);
        $conventional = [...self::CUSTOMER_COLUMNS, ...self::IDENTIFIED_COLUMNS, ...self::ADDRESS_NAMES];
        $targets = [];
        foreach ($columns as $key => $column) {
            $key = (string) $key;
            if (($column['cell'] ?? null) !== 'text' || !empty($column['choices'])) {
                continue;
            }
            if (array_key_exists($key, $declared)) {
                if (is_string($declared[$key]) && $declared[$key] !== '') {
                    $targets[$key] = $declared[$key];
                }
            } elseif (in_array($key, $conventional, true)) {
                $targets[$key] = self::ID_FIELD;
            }
        }

        return $targets;
    }

    /**
     * The customer of each order that rows without a customer_id point to, read once for the page.
     *
     * @return array<string, string> Order id => customer id; guest orders are left out.
     */
    private function orderCustomers(array $items, array $sources, array $targets): array
    {
        $byOrder = array_intersect_key($targets, array_flip([...self::CUSTOMER_COLUMNS, ...self::ADDRESS_NAMES]));
        if (!in_array(self::ID_FIELD, $byOrder, true)) {
            return [];
        }
        $orders = [];
        foreach ($items as $index => $item) {
            $data = $item + ($sources[$index] ?? []);
            if (!array_key_exists(self::ID_FIELD, $data) && $this->isId($data['order_id'] ?? null)) {
                $orders[(int) $data['order_id']] = true;
            }
        }
        if (!$orders) {
            return [];
        }
        $connection = $this->resources->getConnection('sales');
        $select = $connection->select()
            ->from($this->resources->getTableName('sales_order', 'sales'), ['entity_id', 'customer_id'])
            ->where('entity_id IN (?)', array_keys($orders))
            ->where('customer_id IS NOT NULL');

        return array_map('strval', $connection->fetchPairs($select));
    }

    private function isCustomerName(array $data, string $key): bool
    {
        $normalise = static fn (mixed $name): string => is_scalar($name)
            ? mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $name))) : '';
        $customer = $normalise($data['customer_name'] ?? null);
        if ($customer === '') {
            $customer = $normalise(($data['customer_firstname'] ?? '') . ' ' . ($data['customer_lastname'] ?? ''));
        }

        return $customer !== '' && $normalise($data[$key] ?? null) === $customer;
    }

    private function isId(mixed $id): bool
    {
        return (is_int($id) || is_string($id)) && preg_match('/\A[1-9]\d*\z/', (string) $id) === 1;
    }

    private function isAllowed(): bool
    {
        return $this->allowed ??= $this->authorization->isAllowed(self::RESOURCE);
    }

    /** On the customer's own page (and its tabs' grids) every row is that customer, so nothing links. */
    private function onCustomerPage(): bool
    {
        return str_starts_with($this->request->getFullActionName(), 'customer_index_');
    }
}
