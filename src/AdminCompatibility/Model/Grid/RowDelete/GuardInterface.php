<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\RowDelete;

use Magento\Framework\DataObject;

/**
 * Decides, for a grid row, whether the Delete declared in LegacyGrid's rowDeletes (its "guard") can succeed: a record
 * Magento always refuses to delete gets no Delete in its row menu.
 */
interface GuardInterface
{
    public function allows(DataObject $row): bool;
}
