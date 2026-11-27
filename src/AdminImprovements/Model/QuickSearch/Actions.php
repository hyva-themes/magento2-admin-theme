<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Model\QuickSearch;

use Hyva\AdminImprovements\Api\QuickSearch\SearchActionInterface;

class Actions
{
    /** @param array<string, SearchActionInterface> $actions */
    public function __construct(private readonly array $actions = [])
    {
    }

    public function getAllowed(string $code): ?SearchActionInterface
    {
        $action = $this->actions[$code] ?? null;

        return $action instanceof SearchActionInterface && $action->isAllowed() ? $action : null;
    }
}
