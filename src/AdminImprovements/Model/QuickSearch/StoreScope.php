<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Model\QuickSearch;

use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\System\Store;

class StoreScope
{
    public function __construct(private readonly Store $storeStructure)
    {
    }

    /** @return StoreInterface[] */
    public function getStores(): array
    {
        return $this->storeStructure->getStoreCollection();
    }

    public function resolve(mixed $storeId): ?StoreInterface
    {
        if (in_array($storeId, [null, '', '0', 0], true)) {
            return null;
        }

        if ((!is_string($storeId) && !is_int($storeId)) || !ctype_digit((string) $storeId)) {
            throw new \InvalidArgumentException('Invalid store view.');
        }

        foreach ($this->getStores() as $store) {
            if ((string) $store->getId() === (string) $storeId) {
                return $store;
            }
        }

        throw new \InvalidArgumentException('Unavailable store view.');
    }
}
