<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\ProductBulkAttribute;

use Magento\Catalog\Helper\Product\Edit\Action\Attribute;

class Selection
{
    public const PARAM = 'hyva_bulk_attribute_selection';

    public function __construct(private readonly Attribute $helper)
    {
    }

    public function getIds(): array
    {
        $ids = $this->helper->getProductIds();
        if (!is_array($ids) || !$ids) {
            return [];
        }
        $ids = array_unique(array_map('intval', $ids));
        sort($ids, SORT_NUMERIC);

        return $ids[0] > 0 ? $ids : [];
    }

    public function getFingerprint(array $ids, int $store): string
    {
        return hash('sha256', $store . ':' . implode(',', $ids));
    }
}
