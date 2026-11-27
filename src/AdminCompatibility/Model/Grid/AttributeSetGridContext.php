<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Config;
use Magento\Framework\Registry;

class AttributeSetGridContext implements LegacyGridContextInterface
{
    public function __construct(
        private readonly Config $entities,
        private readonly Registry $registry
    ) {
    }

    public function prepare(callable $read): ?array
    {
        if ($this->registry->registry('entityType') !== null) {
            return $read();
        }
        $entityType = $this->entities->getEntityType(Product::ENTITY)->getId();
        if (!$entityType) {
            return null;
        }

        $this->registry->register('entityType', $entityType);
        try {
            return $read();
        } finally {
            $this->registry->unregister('entityType');
        }
    }
}
