<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Model\QuickSearch;

use Hyva\AdminImprovements\Api\QuickSearch\DescribedSearchActionInterface;
use Hyva\AdminImprovements\Api\QuickSearch\SearchActionInterface;

class Actions
{
    /** An action ID the run endpoint accepts. */
    public const CODE_PATTERN = '/\A[a-z][a-z0-9_-]{0,63}\z/';

    /** @param array<string, SearchActionInterface> $actions */
    public function __construct(private readonly array $actions = [])
    {
    }

    public function getAllowed(string $code): ?SearchActionInterface
    {
        $action = $this->actions[$code] ?? null;

        return $action instanceof SearchActionInterface && $action->isAllowed() ? $action : null;
    }

    /**
     * Self-describing actions the current admin may run, in registration order.
     *
     * @return array<string, DescribedSearchActionInterface>
     */
    public function getDescribed(): array
    {
        $described = [];
        foreach ($this->actions as $code => $action) {
            if ($action instanceof DescribedSearchActionInterface && preg_match(self::CODE_PATTERN, (string) $code)
                && $action->isAllowed()
            ) {
                $described[(string) $code] = $action;
            }
        }

        return $described;
    }
}
