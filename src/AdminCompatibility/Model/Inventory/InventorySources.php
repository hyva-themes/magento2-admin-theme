<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Inventory;

use Magento\CatalogInventory\Api\StockConfigurationInterface;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;

/**
 * Multi-Source Inventory for classes that also run on a store without it.
 *
 * MSI is often removed with a composer replace, and a constructor parameter typed with one of its interfaces then
 * breaks every page that builds the class, such as the product editor. Such classes take this instead and ask for an
 * MSI service only in a multi-source branch. Without MSI, Magento keeps one default source: single-source mode, with
 * the legacy stock deciding which product types hold a quantity.
 *
 * MSI is treated as present or absent as a whole, keyed on Magento_InventoryCatalogApi. A caller whose service belongs
 * to an MSI admin module that a store may drop on its own checks has() first and takes its single-source branch.
 */
class InventorySources
{
    private const MODULE = 'Magento_InventoryCatalogApi';
    private const SINGLE_SOURCE_MODE = \Magento\InventoryCatalogApi\Model\IsSingleSourceModeInterface::class;
    private const SOURCE_ITEM_MANAGEMENT =
        \Magento\InventoryConfigurationApi\Model\IsSourceItemManagementAllowedForProductTypeInterface::class;

    private ?bool $available = null;

    public function __construct(
        private readonly Manager $modules,
        private readonly ObjectManagerInterface $objects,
        private readonly StockConfigurationInterface $stockConfiguration
    ) {
    }

    public function isAvailable(): bool
    {
        return $this->available ??= $this->modules->isEnabled(self::MODULE)
            && interface_exists(self::SINGLE_SOURCE_MODE) && interface_exists(self::SOURCE_ITEM_MANAGEMENT);
    }

    public function isSingleSourceMode(): bool
    {
        return !$this->isAvailable() || $this->objects->get(self::SINGLE_SOURCE_MODE)->execute();
    }

    public function isSourceItemManagementAllowed(string $productType): bool
    {
        return $this->isAvailable()
            ? $this->objects->get(self::SOURCE_ITEM_MANAGEMENT)->execute($productType)
            : (bool) $this->stockConfiguration->isQty($productType);
    }

    /**
     * Whether an MSI class or interface exists, for a service outside the modules isAvailable() checks.
     */
    public function has(string $type): bool
    {
        return $this->isAvailable() && (class_exists($type) || interface_exists($type));
    }

    /**
     * A shared MSI service; only call it where isSingleSourceMode() is false or isAvailable() is true.
     *
     * @template T
     * @param class-string<T> $type
     * @return T
     */
    public function get(string $type): object
    {
        return $this->objects->get($type);
    }

    /**
     * A new MSI object, as its generated factory would create it; same precondition as get().
     *
     * @template T
     * @param class-string<T> $type
     * @return T
     */
    public function create(string $type, array $arguments = []): object
    {
        return $this->objects->create($type, $arguments);
    }
}
