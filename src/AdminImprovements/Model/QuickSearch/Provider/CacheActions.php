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
use Hyva\AdminImprovements\Model\QuickSearch\Action\FlushCache;

class CacheActions implements SearchProviderInterface
{
    public function __construct(private readonly FlushCache $flushCache)
    {
    }

    public function getCategory(): string
    {
        return 'actions';
    }

    public function getLabel(): string
    {
        return (string) __('Actions');
    }

    public function isAllowed(): bool
    {
        return $this->flushCache->isAllowed();
    }

    public function search(SearchContext $context): array
    {
        $title = (string) __('Flush Magento Cache');
        foreach ([$title, (string) __('Clear cache'), (string) __('Flush cache'), (string) __('Clean cache')] as $term) {
            if (mb_stripos($term, $context->query) !== false) {
                return [SearchResult::action(
                    $title,
                    FlushCache::CODE,
                    [(string) __('All store views')],
                    (string) __('Action'),
                    global: true
                )];
            }
        }

        return [];
    }
}
