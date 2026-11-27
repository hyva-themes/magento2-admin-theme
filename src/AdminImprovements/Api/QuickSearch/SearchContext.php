<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Api\QuickSearch;

class SearchContext
{
    public function __construct(
        public readonly string $query,
        public readonly ?int $storeId,
        public readonly ?int $websiteId,
        public readonly bool $deep,
        public readonly int $limit
    ) {
    }
}
