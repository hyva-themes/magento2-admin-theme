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
use Hyva\AdminImprovements\Model\QuickSearch\Actions;

/**
 * Lists the registered actions that describe themselves, matched by title and keywords.
 */
class RegisteredActions implements SearchProviderInterface
{
    public function __construct(private readonly Actions $actions)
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
        return $this->actions->getDescribed() !== [];
    }

    public function search(SearchContext $context): array
    {
        $results = [];
        foreach ($this->actions->getDescribed() as $code => $action) {
            $matched = $context->pinIds
                ? in_array($code, $context->pinIds, true)
                : $this->matches($action->getTitle(), $action->getKeywords(), $context->query);
            if (!$matched) {
                continue;
            }
            $labels = [];
            $description = $action->getDescription();
            if ($description !== '') {
                $labels[] = $description;
            }
            if ($action->isGlobal()) {
                $labels[] = (string) __('All store views');
            }
            $results[] = SearchResult::action(
                $action->getTitle(),
                $code,
                $labels,
                (string) __('Action'),
                $action->isGlobal()
            );
            if (count($results) >= $context->limit) {
                break;
            }
        }

        return $results;
    }

    /** Case-insensitive contains match, as for the cache action; an empty query lists the action as a suggestion. */
    private function matches(string $title, array $keywords, string $query): bool
    {
        foreach ([$title, ...$keywords] as $term) {
            if (is_string($term) && mb_stripos($term, $query) !== false) {
                return true;
            }
        }

        return false;
    }
}
