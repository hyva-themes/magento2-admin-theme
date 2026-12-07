<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\View;

/**
 * Counts the records in a pre-made view, for the number on its tab. Optional: declare one only where counting is
 * cheap, and cache the result; the views row asks on every grid render.
 */
interface ViewCountProviderInterface
{
    /**
     * @param array $snapshot The view's effective snapshot (a team redefinition included).
     * @param int|null $storeId The store view the grid is filtered to, if any.
     * @return int|null Null when the view cannot be counted (for example a filter this provider does not know).
     */
    public function count(string $namespace, array $snapshot, ?int $storeId = null): ?int;
}
