<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Model\QuickSearch\Provider;

use Hyva\AdminImprovements\Api\QuickSearch\SearchContext;
use Hyva\AdminImprovements\Api\QuickSearch\SearchProviderInterface;
use Hyva\AdminImprovements\Api\QuickSearch\SearchResult;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DB\Helper;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory;

class OrderSearch implements SearchProviderInterface
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly CollectionFactory $collectionFactory,
        private readonly Helper $dbHelper,
        private readonly UrlInterface $backendUrl
    ) {
    }

    public function getCategory(): string
    {
        return 'orders';
    }

    public function getLabel(): string
    {
        return (string) __('Orders');
    }

    public function isAllowed(): bool
    {
        return $this->authorization->isAllowed('Magento_Sales::actions_view');
    }

    public function search(SearchContext $context): array
    {
        $query = ltrim($context->query, '#');
        if (!$context->pinIds && mb_strlen($query) < 2) {
            return [];
        }

        if ($context->allowedStoreIds === []) {
            return [];
        }

        $collection = $this->collectionFactory->create();
        $collection->addFieldToSelect(['increment_id', 'customer_firstname', 'customer_lastname', 'status']);
        $stores = $context->allowedStoreIds ?? ($context->storeId === null ? null : [$context->storeId]);
        if ($stores !== null) {
            $collection->addFieldToFilter('main_table.store_id', ['in' => $stores]);
        }

        if ($context->pinIds) {
            $collection->addFieldToFilter('main_table.entity_id', ['in' => $context->pinIds]);
        } else {
            $deep = $context->deep && $context->query === $query;
            $pattern = $this->dbHelper->escapeLikeValue($query, ['position' => $deep ? 'any' : 'start']);
            $fields = ['main_table.increment_id'];
            if ($deep) {
                $fields[] = 'main_table.customer_email';
                $fields[] = 'main_table.status';
                $fields[] = "CONCAT_WS(' ', main_table.customer_firstname, main_table.customer_lastname)";
            }
            $connection = $collection->getConnection();
            $matches = array_map(
                static fn (string $field): string => $connection->quoteInto($field . ' LIKE ?', $pattern),
                $fields
            );
            $collection->getSelect()->where(implode(' OR ', $matches));
        }
        $collection->setOrder('main_table.entity_id', 'DESC')->setPageSize($context->limit)->setCurPage(1);

        $results = [];
        foreach ($collection as $order) {
            $name = trim($order->getCustomerFirstname() . ' ' . $order->getCustomerLastname());
            $status = (string) $order->getStatusLabel();
            $results[] = SearchResult::link(
                (string) __('Order #%1', $order->getIncrementId()),
                $this->backendUrl->getUrl('sales/order/view', ['order_id' => $order->getId()]),
                $name === '' ? [$status] : [$name, $status],
                (string) __('Order'),
                (string) $order->getId()
            );
        }

        return $results;
    }
}
