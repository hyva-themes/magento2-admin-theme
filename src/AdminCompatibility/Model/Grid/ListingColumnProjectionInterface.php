<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Ui\Component\Listing\Columns;

interface ListingColumnProjectionInterface
{
    public function apply(Columns $columns): bool;
}
