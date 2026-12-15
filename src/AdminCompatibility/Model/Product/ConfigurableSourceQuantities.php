<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Hyva\AdminCompatibility\Model\Inventory\InventorySources;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Type;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Inventory\Model\ResourceModel\SourceItem as SourceItemResource;
use Magento\InventoryApi\Api\Data\SourceItemInterface;
use Magento\InventoryApi\Api\SourceItemsDeleteInterface;
use Magento\InventoryApi\Api\SourceItemsSaveInterface;
use Magento\InventoryApi\Api\SourceRepositoryInterface;
use Magento\InventoryConfigurableProductAdminUi\Model\GetQuantityInformationPerSource;

/**
 * MSI services are resolved through InventorySources and only for multi-source stores (see supports()), so the product
 * editor still builds this class on a store without MSI.
 */
class ConfigurableSourceQuantities
{
    public const FIELD = 'hyva_admin_configurable_source_quantities';
    public const MAX_QUANTITY = 99999999;

    public function __construct(
        private readonly ScopedSaveToken $tokens,
        private readonly InventorySources $inventoryMode,
        private readonly ProductRepositoryInterface $products,
        private readonly AuthorizationInterface $authorization,
        private readonly ResourceConnection $resource,
        private readonly ConfigurableVariantValues $variantValues
    ) {
    }

    public function prepare(Product $parent, array $rows): array
    {
        if (!$this->supports($parent)) {
            return [];
        }
        $result = [];
        $canAssign = $this->canAssign();
        foreach ($rows as $row) {
            $sources = $this->sourceRows($row['quantity_per_source'] ?? null);
            if ($sources !== null && ($sources || $canAssign)) {
                $id = (int) $row['id'];
                $result[$id] = [
                    'rows' => array_values($sources),
                    'proof' => $this->tokens->issue($parent, $this->purpose($id, $row['sku'], $sources)),
                ];
            }
        }
        return $result;
    }

    public function canAssign(): bool
    {
        return $this->authorization->isAllowed('Magento_InventoryApi::source');
    }

    public function restore(mixed $posted, array $editors, bool $assignable): ?array
    {
        $draft = $this->decode($posted);
        if (!$draft || !isset($editors[$draft['id']])) {
            return null;
        }
        $editor = $editors[$draft['id']];
        $sources = array_column($editor['rows'], null, 'source_code');
        $assigned = $draft['assignments'] ?? [];
        if ((($assigned || !empty($draft['removals'])) && !$assignable) || !$this->tokens->sameSignature($draft['proof'], $editor['proof'])
            || ($staged = $this->stagedSources($draft, $sources)) === null
        ) {
            return null;
        }
        return ['draft' => $draft, 'additions' => array_values(array_intersect_key($staged, $assigned))];
    }

    public function prepareSave(Product $parent, array $post): ?array
    {
        $draft = $this->decode($post[self::FIELD] ?? null);
        $matrix = is_string($post[Configurations::MATRIX] ?? null)
            ? json_decode($post[Configurations::MATRIX], true) : ($post[Configurations::MATRIX] ?? []);
        $selected = is_string($post[Configurations::ASSOCIATED] ?? null)
            ? json_decode($post[Configurations::ASSOCIATED], true) : null;
        if (!$draft || !$this->supports($parent) || !is_array($matrix) || !array_is_list($matrix)
            || !is_array($selected) || !array_is_list($selected) || !empty($post['configurations'])
            || isset($post[ConfigurableDraft::ADDITIONS])
        ) {
            return null;
        }
        $type = $parent->getTypeInstance();
        if (!$type instanceof Configurable) {
            return null;
        }
        $current = array_map('intval', array_merge(...array_values($type->getChildrenIds((int) $parent->getId(), false))));
        sort($current, SORT_NUMERIC);
        sort($selected, SORT_NUMERIC);
        $known = array_flip($current);
        $seen = [];
        foreach ($matrix as $row) {
            $id = $row['id'] ?? null;
            if (!is_array($row) || !is_int($id) || !isset($known[$id]) || isset($seen[$id])
                || (array_key_exists('price', $row) ? !$this->variantValues->isValueChange($row, ['price'])
                    : count($row) !== 4 || ($row['newProduct'] ?? null) !== 0 || ($row['was_changed'] ?? null) !== true
                        || !in_array($row['status'] ?? null, [1, 2], true))
            ) {
                return null;
            }
            $seen[$id] = true;
        }
        return $current === $selected && in_array($draft['id'], $current, true) && $this->currentSources($parent, $draft)
            ? $draft + ['parent' => (int) $parent->getId(), 'variants' => $current] : null;
    }

    public function observerMatrix(Product $parent, array $draft): ?array
    {
        $index = $this->associationIndex($parent, $draft);
        if ($index === null || !($sources = $this->currentSources($parent, $draft))) {
            return null;
        }
        return [$index => ['quantity_per_source' => array_values($sources)]];
    }

    public function applyMembershipChanges(Product $parent, array $draft): bool
    {
        $child = $this->associationIndex($parent, $draft) !== null ? $this->variation($draft['id']) : null;
        if (!$child) {
            return false;
        }
        $sku = $child->getSku();
        $db = $this->resource->getConnection();
        $lock = $db->select()->from($this->resource->getTableName(SourceItemResource::TABLE_NAME_SOURCE_ITEM), ['source_item_id'])
            ->where('sku = ?', $sku)->forUpdate(true);
        $db->beginTransaction();
        try {
            $db->fetchCol($lock);
            $sources = $this->currentSources($parent, $draft, $child);
            if ($sources === null) {
                $db->commit();
                return false;
            }

            // The stock matrix would replace every assignment. Write only the signed draft's changes.
            $updated = array_intersect_key($sources, $draft['changes'] + ($draft['assignments'] ?? []));
            if (!empty($draft['removals'])) {
                $removed = array_map(fn (string $code) => $this->sourceItem($sku, $code), $draft['removals']);
                $this->inventoryMode->get(SourceItemsDeleteInterface::class)->execute($removed);
            }
            if ($updated) {
                $this->inventoryMode->get(SourceItemsSaveInterface::class)->execute(array_map(function (array $source) use ($sku): SourceItemInterface {
                    $item = $this->sourceItem($sku, $source['source_code']);
                    $item->setQuantity($source['quantity_per_source']);
                    $item->setStatus($source['status']);
                    return $item;
                }, array_values($updated)));
            }
            $db->commit();
            return true;
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }

    private function associationIndex(Product $parent, array $draft): ?int
    {
        if ((int) $parent->getId() !== $draft['parent'] || !$this->supports($parent)) {
            return null;
        }
        $ordered = array_map('intval', (array) $parent->getExtensionAttributes()->getConfigurableProductLinks());
        $index = array_search($draft['id'], $ordered, true);
        $sorted = array_values($ordered);
        sort($sorted, SORT_NUMERIC);
        return is_int($index) && $sorted === $draft['variants'] ? $index : null;
    }

    private function sourceItem(string $sku, string $code): SourceItemInterface
    {
        $item = $this->inventoryMode->create(SourceItemInterface::class);
        $item->setSku($sku);
        $item->setSourceCode($code);
        return $item;
    }

    private function supports(Product $product): bool
    {
        return $product->getId() && $product->getTypeId() === Configurable::TYPE_CODE
            && !(int) $product->getStoreId() && !$product->isReadonly() && !$this->inventoryMode->isSingleSourceMode()
            // The source matrix reads MSI's configurable admin module, which a store may remove on its own.
            && $this->inventoryMode->has(GetQuantityInformationPerSource::class);
    }

    private function decode(mixed $payload): ?array
    {
        $draft = is_string($payload) ? json_decode($payload, true, 4) : null;
        return is_array($draft) && !array_diff_key($draft, array_fill_keys(['id', 'proof', 'changes', 'assignments', 'removals'], true))
            && is_int($draft['id'] ?? null) && $draft['id'] > 0
            && is_string($draft['proof'] ?? null) && strlen($draft['proof']) <= 512
            && is_array($draft['changes'] ?? null) && is_array($draft['assignments'] ?? [])
            && is_array($draft['removals'] ?? []) && array_is_list($draft['removals'] ?? [])
            && ($draft['changes'] || !empty($draft['assignments']) || !empty($draft['removals'])) ? $draft : null;
    }

    private function variation(int $id): ?Product
    {
        $child = $this->products->getById($id, true, 0, true);
        return $child instanceof Product && !$child->isReadonly()
            && in_array($child->getTypeId(), [Type::TYPE_SIMPLE, Type::TYPE_VIRTUAL], true) ? $child : null;
    }

    private function currentSources(Product $parent, array $draft, ?Product $child = null): ?array
    {
        $child ??= $this->variation($draft['id']);
        if (!$child) {
            return null;
        }
        $sources = $this->sourceRows($this->inventoryMode->get(GetQuantityInformationPerSource::class)->execute($child->getSku()));
        return $sources !== null
            && $this->tokens->matches($parent, $this->purpose($draft['id'], $child->getSku(), $sources), $draft['proof'])
            ? $this->stagedSources($draft, $sources) : null;
    }

    private function stagedSources(array $draft, array $sources): ?array
    {
        foreach ($draft['changes'] as $code => $quantity) {
            if (!isset($sources[$code]) || !$this->validQuantity($quantity)
                || (float) $sources[$code]['quantity_per_source'] === (float) $quantity
            ) {
                return null;
            }
            $sources[$code]['quantity_per_source'] = $quantity;
        }
        $assigned = $draft['assignments'] ?? [];
        $removed = $draft['removals'] ?? [];
        if (($assigned || $removed) && !$this->canAssign()) {
            return null;
        }
        foreach ($assigned as $code => $quantity) {
            if (isset($sources[$code]) || !$this->validQuantity($quantity)) {
                return null;
            }
            try {
                $source = $this->inventoryMode->get(SourceRepositoryInterface::class)->get((string) $code);
            } catch (NoSuchEntityException) {
                return null;
            }
            if (!$source->isEnabled() || $source->getSourceCode() !== (string) $code) {
                return null;
            }
            $sources[$code] = [
                'source_code' => $source->getSourceCode(),
                'source' => $source->getName(),
                'status' => (int) ($quantity > 0),
                'quantity_per_source' => $quantity,
            ];
        }
        foreach ($removed as $code) {
            if (!is_string($code) || !isset($sources[$code])
                || isset($draft['changes'][$code]) || isset($assigned[$code])
            ) {
                return null;
            }
            unset($sources[$code]);
        }
        return $sources ?: null;
    }

    private function validQuantity(mixed $quantity): bool
    {
        return is_int($quantity) && $quantity >= 0 && $quantity <= self::MAX_QUANTITY;
    }

    private function sourceRows(mixed $rows): ?array
    {
        if (!is_array($rows)) {
            return null;
        }
        $sources = [];
        foreach ($rows as $row) {
            $code = $row['source_code'] ?? null;
            if (!is_array($row) || !is_string($code) || $code === '' || isset($sources[$code]) || !is_string($row['source'] ?? null)
                || !is_numeric($row['quantity_per_source'] ?? null) || !is_finite((float) $row['quantity_per_source'])
                || !in_array($row['status'] ?? null, [0, 1], true)
            ) {
                return null;
            }
            $sources[$code] = [
                'source_code' => $code, 'source' => $row['source'], 'status' => $row['status'],
                'quantity_per_source' => (float) $row['quantity_per_source'],
            ];
        }
        return $sources;
    }

    private function purpose(int $id, string $sku, array $sources): string
    {
        ksort($sources, SORT_STRING);
        return self::FIELD . ':' . hash('sha256', json_encode([$id, $sku, array_values($sources)], JSON_THROW_ON_ERROR));
    }
}
