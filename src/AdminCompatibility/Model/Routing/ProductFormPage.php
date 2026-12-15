<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Inventory\InventorySources;
use Hyva\AdminCompatibility\Model\Product\Form;
use Hyva\AdminCompatibility\Model\Product\EditConflictDraft;
use Hyva\AdminCompatibility\Model\Product\EditRevision;
use Hyva\AdminCompatibility\Model\Product\RejectedSave;
use Hyva\AdminCompatibility\Model\Product\ScopedComposite;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Hyva\AdminFoundation\Model\Routing\RouteCapabilityInterface;
use Magento\Catalog\Api\Data\ProductAttributeInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Controller\Adminhtml\Product\Builder;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Type;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Downloadable\Model\Product\Type as DownloadableType;
use Magento\Eav\Api\AttributeSetRepositoryInterface;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Registry;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class ProductFormPage implements RouteCapabilityInterface
{
    public const EDIT_ACTION = 'catalog_product_edit';
    public const CREATE_ACTION = 'catalog_product_new';
    public const ATTRIBUTE_SET_PREVIEW = 'hyva_admin_product_set_preview';
    // Opens a new product without the refused save Magento keeps in the session (Discard on the new product form).
    public const DISCARD = 'hyva_admin_product_discard';
    private const SOURCE_TYPES = [Type::TYPE_SIMPLE, Type::TYPE_VIRTUAL, DownloadableType::TYPE_DOWNLOADABLE];
    private const NATIVE_TYPES = [...self::SOURCE_TYPES, ...ScopedComposite::TYPES];
    // Grouped::TYPE_CODE and Bundle::TYPE_CODE, spelled out: reading the constants would load those optional modules.
    private const GROUPED = 'grouped';
    private const BUNDLE = 'bundle';

    private ?array $prepared = null;

    public function __construct(
        private readonly ProductRepositoryInterface $products,
        private readonly Builder $builder,
        private readonly StoreManagerInterface $stores,
        private readonly Form $form,
        private readonly AuthorizationInterface $authorization,
        private readonly InventorySources $inventoryMode,
        private readonly DataPersistorInterface $draft,
        private readonly LoggerInterface $logger,
        private readonly AttributeSetRepositoryInterface $attributeSets,
        private readonly EavConfig $eav,
        private readonly Registry $registry,
        private readonly RejectedSave $rejectedSave,
        private readonly EditRevision $editRevision,
        private readonly EditConflictDraft $conflicts,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly array $sourceTypes = []
    ) {
    }

    public function prepare(RequestInterface $request): bool
    {
        $id = $request->getParam('id');
        $store = $request->getParam('store', 0);
        $set = $request->getParam('set');
        $type = $request->getParam('type');
        if (ProductFrame::isRequested($request)
            || !$this->authorization->isAllowed('Magento_Catalog::products')
            || (!is_int($store) && !is_string($store)) || !ctype_digit((string) $store)
            || ($set !== null && ((!is_int($set) && !is_string($set)) || !ctype_digit((string) $set)))
            || ($type !== null && !is_string($type))
        ) {
            return false;
        }
        if ($request->getActionName() === 'new') {
            return $this->prepareCreate($request, $id, (int) $store, (int) $set, $type ?? Type::DEFAULT_TYPE);
        }
        if ((!is_int($id) && !is_string($id)) || !ctype_digit((string) $id) || (int) $id <= 0) {
            return false;
        }
        if ($this->prepared !== null) {
            return $this->prepared['id'] === (int) $id;
        }

        $previousStore = $this->stores->getStore()->getId();
        try {
            $this->stores->setCurrentStore($this->stores->getStore((int) $store));
            $product = $this->products->getById((int) $id, true, (int) $store);
            if (!$product instanceof Product) {
                return false;
            }

            $setPreview = $request->getParam(self::ATTRIBUTE_SET_PREVIEW) === '1';
            if ($setPreview && ((int) $store !== Store::DEFAULT_STORE_ID || $set === null || !$this->isProductSet((int) $set)
                || $this->draft->get('catalog_product')
            )) {
                $this->diagnostics->record('product-editor-unsupported-attribute-set-preview');
                return false;
            }

            $productType = $product->getTypeId();
            $this->prepared = [
                'id' => (int) $id,
                'name' => (string) $product->getName(),
                'store' => (int) $store,
                'set' => (int) ($set ?? $product->getAttributeSetId()),
                'type' => $type ?: $productType,
                'native' => false,
            ];
            $conflict = $this->conflicts->take($request->getParam(EditConflictDraft::PARAM), (int) $id, (int) $store);
            if ($conflict) {
                $this->prepared['conflictReview'] = $this->editRevision->reviewData(
                    (int) $id,
                    (int) $store,
                    $conflict['post'],
                    $this->editRevision->read($product, $conflict['revision']),
                    true
                );
            }
            $fallback = match (true) {
                !$this->isNativeType($productType) => 'product-editor-unsupported-type',
                (int) $store !== Store::DEFAULT_STORE_ID
                    && !in_array((int) $store, $product->getStoreIds(), false) => 'product-editor-unassigned-store',
                ($type && $type !== $productType)
                    || (!$setPreview && $set !== null && (int) $set !== (int) $product->getAttributeSetId())
                    || ($setPreview && $product->isLockedAttribute('attribute_set_id')) => 'product-editor-attribute-set-or-type-mismatch',
                (bool) $product->isReadonly() => 'product-editor-read-only',
                // Locked by a module for this admin, such as Adobe Commerce's website permissions for a role limited
                // to some of the product's websites: Magento's form shows those fields read-only. The websites alone
                // are locked for every limited role; the product form shows their switches read-only itself.
                (bool) array_diff($product->getLockedAttributes(), ['website_ids']) => 'product-editor-locked-attributes',
                !$this->supportsInventory($productType, (int) $store) => 'product-editor-unsupported-inventory',
                $request->getParam(ProductFrame::WORKSPACE_PARAM) === 'magento' => 'product-editor-original-workspace-requested',
                default => null,
            };
            if ($fallback !== null) {
                $this->diagnostics->record($fallback, ['productType' => $productType]);
                return true;
            }
            $draft = $conflict['post'] ?? $this->draft->get('catalog_product');
            if (!$conflict && $draft && !$this->rejectedSave->isMarked($draft)) {
                // A rejected save from Magento's page: its form applies a session draft only to a new product, so
                // an existing product shows its saved values and the draft stays in the session, as there.
                $draft = null;
            }
            if (!$conflict && $this->rejectedSave->isMarked($draft) && !$this->rejectedSave->appliesTo($product)) {
                // Left by the Hyvä editor of another product: Magento's page would not show it either.
                $draft = null;
            }
            if ($draft && !$this->rejectedSave->appliesTo($product)) {
                $this->diagnostics->record('product-editor-original-draft');
                return true;
            }

            $product = $this->builder->build($request);
            $unrelatedDraft = $conflict ? $this->draft->get('catalog_product') : null;
            if ($unrelatedDraft !== null) {
                $this->draft->clear('catalog_product');
            }
            try {
                $prepared = $product instanceof Product ? $this->form->prepare($product) : null;
            } finally {
                if ($unrelatedDraft !== null) {
                    $this->draft->set('catalog_product', $unrelatedDraft);
                }
            }
            if ($setPreview && empty($prepared['attributeSets'])) {
                $this->diagnostics->record('product-editor-unsupported-attribute-set-preview');
                return false;
            }
            if ($prepared !== null && $this->hasInventoryControls($prepared, $productType, true)) {
                $revision = $conflict['revision'] ?? $this->editRevision->issue($product, $prepared);
                if ($draft && !$conflict && $this->rejectedSave->isMarked($draft)
                    && !$this->rejectedSave->matches($product, $draft, $prepared)
                ) {
                    // A rejected save of another product, or of an older version of this one: leave it alone.
                    $draft = null;
                } elseif ($draft && !$conflict) {
                    // Magento keeps a rejected save in the session until the next successful save. Once this page
                    // has shown it, it is the form's unsaved state: reloading or Discard returns to the saved product.
                    $this->draft->clear('catalog_product');
                }
                if ($draft) {
                    $prepared = $this->rejectedSave->restore($product, $prepared, $draft);
                    if ($prepared === null) {
                        $this->diagnostics->record('product-editor-unsupported-draft');
                        return true;
                    }
                }
                unset($this->prepared['conflictReview']);
                $prepared = $this->rejectedSave->addProof($product, $prepared);
                $this->prepared = ['native' => true, 'editRevision' => $revision] + $this->prepared + $prepared;
            } elseif ($prepared !== null) {
                $this->diagnostics->record('product-editor-missing-inventory-controls', ['productType' => $productType]);
            } else {
                $this->diagnostics->record('product-editor-form-unavailable', ['component' => 'product_form']);
            }
        } catch (\Throwable $error) {
            $this->diagnostics->record('form-preparation-failed', ['component' => 'product_form']);
            $this->logger->warning('Hyvä Admin could not prepare the product form.', ['exception' => $error]);
        } finally {
            $this->stores->setCurrentStore($previousStore);
        }

        return $this->prepared !== null;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    private function prepareCreate(RequestInterface $request, mixed $id, int $store, int $set, string $type): bool
    {
        $draft = $this->draft->get('catalog_product');
        if ($draft && $this->rejectedSave->isMarked($draft) && $request instanceof Http && $request->isGet()
            && $request->getQueryValue(self::DISCARD) === '1'
        ) {
            $this->draft->clear('catalog_product');
            $draft = null;
        }
        $fallback = match (true) {
            $id !== null || $store !== Store::DEFAULT_STORE_ID || $set <= 0
                || $request->getParam('popup') => 'product-editor-unsupported-creation-context',
            !$this->isNativeType($type) => 'product-editor-unsupported-type',
            !$this->supportsInventory($type, $store) => 'product-editor-unsupported-inventory',
            $draft && !$this->rejectedSave->isMarked($draft) => 'product-editor-original-draft',
            $request->getParam(ProductFrame::WORKSPACE_PARAM) === 'magento' => 'product-editor-original-workspace-requested',
            default => null,
        };
        if ($fallback !== null) {
            $this->diagnostics->record($fallback);
            return false;
        }
        if ($this->prepared !== null) {
            return $this->prepared['id'] === 0 && $this->prepared['set'] === $set && $this->prepared['type'] === $type;
        }

        try {
            if (!$this->isProductSet($set)) {
                return false;
            }
            $previousStore = $this->stores->getStore()->getId();
            $this->stores->setCurrentStore($store);
            try {
                $product = $this->registry->registry('current_product') ?? $this->builder->build($request);
                if (!$product instanceof Product || $product->getId() || $product->isReadonly()
                    || $product->getTypeId() !== $type || (int) $product->getAttributeSetId() !== $set
                    || ($draft && !$this->rejectedSave->appliesTo($product))
                ) {
                    return false;
                }
                $prepared = $this->prepareNewForm($product, $draft);
            } finally {
                $this->stores->setCurrentStore($previousStore);
            }
            if ($prepared !== null && $this->hasInventoryControls($prepared, $type)) {
                $this->prepared = [
                    'id' => 0,
                    'name' => (string) __('New Product'),
                    'store' => $store,
                    'set' => $set,
                    'type' => $type,
                    'native' => true,
                ] + $this->rejectedSave->addProof($product, $prepared);
            } elseif ($prepared !== null) {
                $this->diagnostics->record('product-editor-missing-inventory-controls');
            } else {
                $this->diagnostics->record('product-editor-form-unavailable', ['component' => 'product_form']);
            }
        } catch (NoSuchEntityException) {
            return false;
        } catch (\Throwable $error) {
            $this->diagnostics->record('form-preparation-failed', ['component' => 'product_form']);
            $this->logger->warning('Hyvä Admin could not prepare the new product form.', ['exception' => $error]);
        }
        return $this->prepared !== null;
    }

    private function prepareNewForm(Product $product, mixed $draft): ?array
    {
        if (!$draft) {
            return $this->form->prepare($product);
        }

        // Start from Magento's prepared defaults without letting its EAV modifier consume the pending draft.
        $this->draft->clear('catalog_product');
        try {
            $prepared = $this->form->prepare($product);
        } finally {
            $this->draft->set('catalog_product', $draft);
        }
        return $prepared !== null && $this->rejectedSave->matches($product, $draft)
            ? $this->rejectedSave->restore($product, $prepared, $draft)
            : $prepared;
    }

    /**
     * Other modules' product types that keep their own stock like Simple products, such as Adobe Commerce gift cards,
     * are declared in DI as `sourceTypes` (type code => true).
     */
    private function isSourceType(string $type): bool
    {
        return in_array($type, self::SOURCE_TYPES, true) || ($this->sourceTypes[$type] ?? false) === true;
    }

    private function isNativeType(string $type): bool
    {
        return in_array($type, self::NATIVE_TYPES, true) || $this->isSourceType($type);
    }

    private function isProductSet(int $set): bool
    {
        $entityType = $this->eav->getEntityType(ProductAttributeInterface::ENTITY_TYPE_CODE);
        return (int) $this->attributeSets->get($set)->getEntityTypeId() === (int) $entityType->getId();
    }

    private function supportsInventory(string $type, int $store): bool
    {
        return $store !== Store::DEFAULT_STORE_ID || $this->inventoryMode->isSingleSourceMode()
            || $this->isSourceType($type) || $this->usesChildInventory($type);
    }

    private function hasInventoryControls(array $prepared, string $type, bool $existing = false): bool
    {
        $groups = array_column($prepared['groups'], null, 'id');
        return $prepared['scoped'] || $this->inventoryMode->isSingleSourceMode() || isset($groups['sources'])
            || ($this->usesChildInventory($type)
                && ($type !== Configurable::TYPE_CODE || !empty($groups['configurable']['data'][
                    $existing ? 'sourceMatrix' : 'generationSourcePicker'
                ])));
    }

    private function usesChildInventory(string $type): bool
    {
        return in_array($type, [self::GROUPED, self::BUNDLE, Configurable::TYPE_CODE], true)
            && !$this->inventoryMode->isSourceItemManagementAllowed($type);
    }
}
