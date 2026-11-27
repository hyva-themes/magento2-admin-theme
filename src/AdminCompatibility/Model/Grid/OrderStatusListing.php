<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

class OrderStatusListing extends LegacyListing
{
    public function getGrid(): array
    {
        $grid = parent::getGrid();
        if (($grid['columns']['unassign']['cell'] ?? null) !== 'actions' || !isset($grid['columns']['native_actions'])) {
            return $grid;
        }

        unset($grid['columns']['unassign']);
        foreach ($grid['items'] as &$row) {
            $row['native_actions'] += $row['unassign'];
            unset($row['unassign']);
        }
        unset($row);

        return $grid;
    }
}
