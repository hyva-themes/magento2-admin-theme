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
use Magento\Cms\Api\Data\PageInterface;
use Magento\Cms\Model\ResourceModel\Page\CollectionFactory;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DB\Helper;
use Magento\Framework\EntityManager\MetadataPool;

class CmsPageSearch implements SearchProviderInterface
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly CollectionFactory $collectionFactory,
        private readonly Helper $dbHelper,
        private readonly MetadataPool $metadata,
        private readonly UrlInterface $backendUrl
    ) {
    }

    public function getCategory(): string
    {
        return 'content';
    }

    public function getLabel(): string
    {
        return (string) __('Content');
    }

    public function isAllowed(): bool
    {
        return $this->authorization->isAllowed('Magento_Cms::save');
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
        $linkField = $this->metadata->getMetadata(PageInterface::class)->getLinkField();
        $collection->addFieldToSelect(['title', 'identifier', $linkField]);
        $stores = $context->allowedStoreIds ?? $context->storeId;
        if ($stores !== null) {
            $collection->addStoreFilter($stores);
        }

        if ($context->pinIds) {
            $collection->addFieldToFilter('main_table.page_id', ['in' => $context->pinIds]);
        } else {
            $fields = ['main_table.title', 'main_table.identifier'];
            if ($context->deep) {
                $fields[] = 'main_table.content_heading';
                $fields[] = 'main_table.content';
            }
            $position = $context->deep ? 'any' : 'start';
            $pattern = $this->dbHelper->escapeLikeValue($context->query, ['position' => $position]);
            $collection->addFieldToFilter($fields, array_fill(0, count($fields), ['like' => $pattern]));
        }
        $collection->setOrder('main_table.page_id', 'DESC')->setPageSize($context->limit)->setCurPage(1);

        $results = [];
        foreach ($collection as $page) {
            $title = (string) $page->getTitle();
            $identifier = (string) $page->getIdentifier();
            if ($title === '') {
                $title = $identifier !== '' ? $identifier : (string) __('Page #%1', $page->getId());
            }
            $results[] = SearchResult::link(
                $title,
                $this->backendUrl->getUrl('cms/page/edit', ['page_id' => $page->getId()]),
                $identifier !== '' && $identifier !== $title ? [$identifier] : [],
                (string) __('Page'),
                (string) $page->getId()
            );
        }

        return $results;
    }
}
