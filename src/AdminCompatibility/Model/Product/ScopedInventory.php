<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Hyva\AdminCompatibility\Model\Inventory\InventorySources;
use Magento\Catalog\Model\Product;
use Magento\Framework\View\Element\UiComponentInterface;

class ScopedInventory
{
    public const MARKER = 'hyva_admin_scoped_inventory';

    public function __construct(
        private readonly InventorySources $inventoryMode,
        private readonly ScopedSaveToken $tokens
    ) {
    }

    public function prepare(Product $product, UiComponentInterface $form, array $source): ?array
    {
        $multiSource = $this->isMultiSource();
        if ($multiSource) {
            $section = $form->getComponent('sources');
            $managed = $this->inventoryMode->isSourceItemManagementAllowed($product->getTypeId());
            $assigned = $source['sources']['assigned_sources'] ?? null;
            if ($managed !== (bool) $section?->getData('config/visible')
                || ($managed && ($section->getData('config/dataScope') !== 'data.sources'
                    || $section->getComponent('assigned_sources')?->getData('config/identificationProperty') !== 'source_code'
                    || !is_array($assigned)))
                || (!$managed && $assigned !== null)
            ) {
                return null;
            }
        }

        return [
            'marker' => $this->tokens->issue($product, $this->purpose($product, $multiSource)),
            'multiSource' => $multiSource,
        ];
    }

    public function isMultiSource(): bool
    {
        return !$this->inventoryMode->isSingleSourceMode();
    }

    public function matches(Product $product, bool $multiSource, string $token): bool
    {
        return $this->tokens->matches($product, $this->purpose($product, $multiSource), $token);
    }

    private function purpose(Product $product, bool $multiSource): string
    {
        return self::MARKER . ':' . $product->getTypeId() . ':' . (int) $multiSource;
    }
}
