<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Api\QuickSearch;

/**
 * What a provider is asked to find, and the store scope it must respect.
 *
 * @api
 */
class SearchContext
{
    /**
     * @param list<string> $pinIds Non-sensitive record identifiers to look up in the current scope.
     * @param ?int[] $allowedStoreIds Restricted role store views, narrowed to the selected view when supplied.
     * @param ?int[] $allowedWebsiteIds Websites containing those allowed store views.
     */
    public function __construct(
        public readonly string $query,
        public readonly ?int $storeId,
        public readonly ?int $websiteId,
        public readonly bool $deep,
        public readonly int $limit,
        public readonly array $pinIds = [],
        public readonly ?array $allowedStoreIds = null,
        public readonly ?array $allowedWebsiteIds = null
    ) {
    }
}
