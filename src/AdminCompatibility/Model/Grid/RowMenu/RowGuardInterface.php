<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\RowMenu;

/**
 * Decides whether a row menu item declared in a listing's `row_menu` presentation option applies to a row (an order
 * that can still be cancelled, one that has a shipment to print). It gets the row and every row on the page, so it can
 * look them up in one query.
 */
interface RowGuardInterface
{
    /**
     * True when the row menu item applies to the row.
     *
     * @param array $row the row as the grid prints it (column values, massaction_id)
     * @param list<array> $rows every row on the page
     * @return bool
     */
    public function allows(array $row, array $rows): bool;
}
