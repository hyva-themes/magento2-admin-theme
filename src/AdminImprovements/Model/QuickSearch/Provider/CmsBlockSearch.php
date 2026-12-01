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
use Magento\Cms\Api\Data\BlockInterface;
use Magento\Cms\Model\ResourceModel\Block\CollectionFactory;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DB\Helper;
use Magento\Framework\EntityManager\MetadataPool;

class CmsBlockSearch implements SearchProviderInterface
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
        return $this->authorization->isAllowed('Magento_Cms::block');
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
        $linkField = $this->metadata->getMetadata(BlockInterface::class)->getLinkField();
        $collection->addFieldToSelect(['title', 'identifier', $linkField]);
        $stores = $context->allowedStoreIds ?? $context->storeId;
        if ($stores !== null) {
            $collection->addStoreFilter($stores);
        }

        if ($context->pinIds) {
            $collection->addFieldToFilter('main_table.block_id', ['in' => $context->pinIds]);
        } else {
            $fields = ['main_table.title', 'main_table.identifier'];
            if ($context->deep) {
                $fields[] = 'main_table.content';
            }
            $position = $context->deep ? 'any' : 'start';
            $pattern = $this->dbHelper->escapeLikeValue($context->query, ['position' => $position]);
            $collection->addFieldToFilter($fields, array_fill(0, count($fields), ['like' => $pattern]));
        }
        $collection->setOrder('main_table.block_id', 'DESC')->setPageSize($context->limit)->setCurPage(1);

        $results = [];
        foreach ($collection as $block) {
            $results[] = SearchResult::link(
                (string) $block->getTitle(),
                $this->backendUrl->getUrl('cms/block/edit', ['block_id' => $block->getId()]),
                [(string) $block->getIdentifier()],
                (string) __('Block'),
                (string) $block->getId()
            );
        }

        return $results;
    }
}
