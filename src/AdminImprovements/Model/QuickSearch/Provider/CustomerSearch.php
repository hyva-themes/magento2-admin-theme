<?php
declare(strict_types=1);

namespace Hyva\AdminImprovements\Model\QuickSearch\Provider;

use Hyva\AdminImprovements\Api\QuickSearch\SearchContext;
use Hyva\AdminImprovements\Api\QuickSearch\SearchProviderInterface;
use Hyva\AdminImprovements\Api\QuickSearch\SearchResult;
use Magento\Backend\Model\UrlInterface;
use Magento\Customer\Model\ResourceModel\Customer\CollectionFactory;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DB\Helper;

class CustomerSearch implements SearchProviderInterface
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
        return 'customers';
    }

    public function getLabel(): string
    {
        return (string) __('Customers');
    }

    public function isAllowed(): bool
    {
        return $this->authorization->isAllowed('Magento_Customer::manage');
    }

    public function search(SearchContext $context): array
    {
        if (mb_strlen($context->query) < 2) {
            return [];
        }

        $collection = $this->collectionFactory->create();
        $collection->addAttributeToSelect(['firstname', 'lastname', 'email']);
        if ($context->storeId !== null) {
            $collection->addAttributeToFilter('store_id', $context->storeId);
        }

        $position = $context->deep ? 'any' : 'start';
        $pattern = $this->dbHelper->escapeLikeValue($context->query, ['position' => $position]);
        $connection = $collection->getConnection();
        $matches = [
            $connection->quoteInto('e.email LIKE ?', $pattern),
            $connection->quoteInto('e.firstname LIKE ?', $pattern),
            $connection->quoteInto('e.lastname LIKE ?', $pattern),
        ];
        if (str_contains($context->query, ' ')) {
            $matches[] = $connection->quoteInto("CONCAT_WS(' ', e.firstname, e.lastname) LIKE ?", $pattern);
        }
        $collection->getSelect()->where(implode(' OR ', $matches));
        $collection->addAttributeToSort('entity_id', 'DESC')->setPageSize($context->limit)->setCurPage(1);

        $results = [];
        foreach ($collection as $customer) {
            $name = trim($customer->getFirstname() . ' ' . $customer->getLastname());
            $email = (string) $customer->getEmail();
            $results[] = SearchResult::link(
                $name !== '' ? $name : $email,
                $this->backendUrl->getUrl('customer/index/edit', ['id' => $customer->getId()]),
                $name !== '' ? [$email] : [],
                (string) __('Customer')
            );
        }

        return $results;
    }
}
