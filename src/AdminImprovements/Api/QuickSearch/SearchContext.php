<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Api\QuickSearch;

final readonly class SearchContext
{
    public function __construct(
        public string $query,
        public ?int $storeId,
        public ?int $websiteId,
        public bool $deep,
        public int $limit
    ) {
    }
}
