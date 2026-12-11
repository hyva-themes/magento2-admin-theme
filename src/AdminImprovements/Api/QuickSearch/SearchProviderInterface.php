<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Api\QuickSearch;

/**
 * A source of Quick Search results. Register it in the `providers` argument of
 * Hyva\AdminImprovements\Model\QuickSearch\Search; its item name is the provider code.
 *
 * @api
 */
interface SearchProviderInterface
{
    public function getCategory(): string;

    public function getLabel(): string;

    public function isAllowed(): bool;

    /** @return list<SearchResult> */
    public function search(SearchContext $context): array;
}
