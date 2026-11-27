<?php
declare(strict_types=1);

namespace Hyva\AdminImprovements\Api\QuickSearch;

interface SearchActionInterface
{
    public function isAllowed(): bool;

    public function getConfirmation(): string;

    public function execute(SearchContext $context): string;
}
