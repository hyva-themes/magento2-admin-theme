<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Ui\Component\Listing\Columns;

interface ListingColumnProjectionInterface
{
    public function apply(Columns $columns): bool;
}
