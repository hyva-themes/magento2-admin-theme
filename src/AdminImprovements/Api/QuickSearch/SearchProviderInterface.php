<?php
declare(strict_types=1);

namespace Hyva\AdminImprovements\Api\QuickSearch;

interface SearchProviderInterface
{
    public function getCategory(): string;

    public function getLabel(): string;

    public function isAllowed(): bool;

    /** @return list<SearchResult> */
    public function search(SearchContext $context): array;
}
