<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Model\QuickSearch;

use Hyva\AdminCompatibility\Model\AdminStoreScope;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\System\Store;

class StoreScope
{
    public function __construct(
        private readonly Store $storeStructure,
        private readonly AdminStoreScope $adminScope
    ) {
    }

    /** @return StoreInterface[] */
    public function getStores(): array
    {
        $allowed = $this->adminScope->storeIds();
        return $allowed === null ? $this->storeStructure->getStoreCollection() : $this->permittedStores($allowed);
    }

    /** @return array{list<int>|null, list<int>|null} */
    public function allowedIds(?StoreInterface $selected): array
    {
        $allowed = $this->adminScope->storeIds();
        if ($allowed === null) {
            return [null, null];
        }
        $stores = [];
        $websites = [];
        foreach ($this->permittedStores($allowed) as $store) {
            $id = (int) $store->getId();
            if (!$selected || $id === (int) $selected->getId()) {
                $stores[] = $id;
                $websites[] = (int) $store->getWebsiteId();
            }
        }
        return [$stores, array_values(array_unique($websites))];
    }

    private function permittedStores(array $ids): array
    {
        return array_filter(
            $this->storeStructure->getStoreCollection(),
            static fn (StoreInterface $store): bool => in_array((int) $store->getId(), $ids, true)
        );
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
