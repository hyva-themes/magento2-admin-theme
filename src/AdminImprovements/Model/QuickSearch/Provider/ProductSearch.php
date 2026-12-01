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
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DB\Helper;

class ProductSearch implements SearchProviderInterface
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
        return 'products';
    }

    public function getLabel(): string
    {
        return (string) __('Products');
    }

    public function isAllowed(): bool
    {
        return $this->authorization->isAllowed('Magento_Catalog::products');
    }

    public function search(SearchContext $context): array
    {
        if (!$context->pinIds && mb_strlen($context->query) < 2) {
            return [];
        }

        if ($context->allowedStoreIds === []) {
            return [];
        }

        $collection = $this->collectionFactory->create();
        $collection->setStoreId($context->storeId ?? 0);
        $websites = $context->allowedWebsiteIds ?? $context->websiteId;
        if ($websites !== null) {
            $collection->addWebsiteFilter($websites);
        }

        $collection->addAttributeToSelect(['name', 'sku']);
        if ($context->pinIds) {
            $collection->addAttributeToFilter('entity_id', ['in' => $context->pinIds]);
        } else {
            $position = $context->deep ? 'any' : 'start';
            $pattern = $this->dbHelper->escapeLikeValue($context->query, ['position' => $position]);
            $matches = [
                ['attribute' => 'sku', 'like' => $pattern],
                ['attribute' => 'name', 'like' => $pattern],
            ];
            if ($context->deep) {
                $matches[] = ['attribute' => 'url_key', 'like' => $pattern];
            }
            $collection->addAttributeToFilter($matches, null, 'left');
        }
        $collection->addAttributeToSort('entity_id', 'DESC')->setPageSize($context->limit)->setCurPage(1);

        $results = [];
        foreach ($collection as $product) {
            $parameters = ['id' => $product->getId()];
            if ($context->storeId !== null) {
                $parameters['store'] = $context->storeId;
            }
            $sku = (string) $product->getSku();
            $name = (string) $product->getName();
            $results[] = SearchResult::link(
                $name !== '' ? $name : $sku,
                $this->backendUrl->getUrl('catalog/product/edit', $parameters),
                $name !== '' ? [$sku] : [],
                (string) __('Product'),
                (string) $product->getId()
            );
        }

        return $results;
    }
}
