<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\BulkInventory;

use Hyva\AdminCompatibility\Model\Inventory\InventorySources;
use Magento\Backend\Model\Session;
use Magento\InventoryCatalogAdminUi\Model\BulkSessionProductsStorage;
use Magento\Framework\Serialize\Serializer\Serialize;

class Selection
{
    public const PARAM = 'hyva_bulk_inventory_intent';
    private const SESSION_KEY = 'hyva_admin_bulk_inventory_intent';

    public function __construct(
        private readonly Serialize $serializer,
        private readonly InventorySources $inventory,
        private readonly Session $session
    ) {
    }

    public function getSkus(): array
    {
        if (!$this->inventory->has(BulkSessionProductsStorage::class)) {
            return [];
        }
        try {
            $skus = $this->inventory->get(BulkSessionProductsStorage::class)->getProductsSkus();
        } catch (\TypeError) {
            return [];
        }
        if (array_filter($skus, static fn ($sku): bool => !is_string($sku) || $sku === '')) {
            return [];
        }
        $skus = array_unique($skus);
        sort($skus, SORT_STRING);

        return $skus;
    }

    public function create(string $operation, array $skus): string
    {
        $token = bin2hex(random_bytes(16));
        $this->session->setData(self::SESSION_KEY, [
            'token' => $token,
            'selection' => $this->fingerprint($operation, $skus),
        ]);

        return $token;
    }

    public function matches(mixed $token, string $operation, array $skus): bool
    {
        $intent = $this->session->getData(self::SESSION_KEY);
        return is_array($intent) && is_string($token) && $skus && hash_equals($intent['token'], $token)
            && hash_equals($intent['selection'], $this->fingerprint($operation, $skus));
    }

    public function consume(): void
    {
        $this->session->unsetData(self::SESSION_KEY);
    }

    private function fingerprint(string $operation, array $skus): string
    {
        return hash('sha256', $this->serializer->serialize([$operation, $skus]));
    }
}
