<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

interface ListingActionAdapterInterface
{
    public function supports(string $namespace, string $name, array $action): bool;

    /** Return a standard Magento action, or null when the original grid is required. */
    public function translate(array $action, array $row): ?array;
}
