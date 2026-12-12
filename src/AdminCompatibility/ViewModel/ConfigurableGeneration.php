<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Hyva\AdminCompatibility\Model\Product\ConfigurableConversion;
use Hyva\AdminCompatibility\Model\Product\ConfigurableExpansion;
use Hyva\AdminCompatibility\Model\Product\ConfigurableGenerationChoices;
use Hyva\AdminCompatibility\Model\Product\Configurations;
use Hyva\AdminCompatibility\Model\Product\GeneratedVariationSources;
use Hyva\AdminCompatibility\Model\Product\VariationMediaStage;
use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Model\Locator\LocatorInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Backend\Sku;
use Magento\Catalog\Model\Product\AttributeSet\Options as AttributeSets;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\InventoryCatalogApi\Model\IsSingleSourceModeInterface;
use Magento\Store\Model\StoreManagerInterface;

class ConfigurableGeneration implements ArgumentInterface
{
    /**
     * Takes the services that decide whether and how the native editor can generate a product's configurations.
     *
     * @param ConfigurableGenerationChoices $choices
     * @param GeneratedVariationSources $sources
     * @param AuthorizationInterface $authorization
     * @param IsSingleSourceModeInterface $inventoryMode
     * @param LocatorInterface $locator
     * @param ConfigurableConversion $conversion
     * @param VariationMediaStage $media
     * @param ConfigurableExpansion $expansion
     * @param UrlInterface $url
     * @param AttributeSets $attributeSets
     * @param StoreManagerInterface $stores
     */
    public function __construct(
        private readonly ConfigurableGenerationChoices $choices,
        private readonly GeneratedVariationSources $sources,
        private readonly AuthorizationInterface $authorization,
        private readonly IsSingleSourceModeInterface $inventoryMode,
        private readonly LocatorInterface $locator,
        private readonly ConfigurableConversion $conversion,
        private readonly VariationMediaStage $media,
        private readonly ConfigurableExpansion $expansion,
        private readonly UrlInterface $url,
        private readonly AttributeSets $attributeSets,
        private readonly StoreManagerInterface $stores
    ) {
    }

    /**
     * The configuration generator's settings for the attribute set, or [] when it cannot be offered.
     *
     * @param int $attributeSet
     * @param int $productId The product being converted to a configurable one, or 0 for a new product.
     * @param string|null $uploadUrl Where variation images are uploaded.
     * @param array|null $sourcePicker The source picker, required with multiple inventory sources.
     * @param bool $expand Whether to edit an existing configurable product's configurations.
     * @return array
     */
    public function getConfig(
        int $attributeSet,
        int $productId = 0,
        ?string $uploadUrl = null,
        ?array $sourcePicker = null,
        bool $expand = false
    ): array {
        $multipleSources = !$this->inventoryMode->execute();
        if (!$attributeSet || !$this->authorization->isAllowed('Magento_Catalog::products')
            || ($multipleSources && ($productId || !$sourcePicker)) || ($expand && $productId)
        ) {
            return [];
        }
        $proof = null;
        if ($productId) {
            $product = $this->locator->getProduct();
            if (!$product instanceof Product || (int) $product->getId() !== $productId
                || (int) $product->getAttributeSetId() !== $attributeSet
                || !($proof = $this->conversion->prepare($product))
            ) {
                return [];
            }
        }

        $choices = $this->choices->forAttributeSet($attributeSet);
        $expansion = null;
        $edit = null;
        if ($choices && $expand && !$multipleSources) {
            // Single-source sites edit the configurations as Magento's wizard does: options and values can be added
            // and removed. Magento's Save applies the result; the links proof checks the saved links are unchanged.
            // Every option Magento's wizard offers; one outside the attribute set is added to a set on save.
            $choices = $this->choices->eligible($attributeSet);
            $product = $this->locator->getProduct();
            $edit = $product instanceof Product && (int) $product->getAttributeSetId() === $attributeSet
                ? $this->expansion->edit($product, $choices) : null;
            if (!$edit) {
                return [];
            }
            $choices = $edit['attributes'];
        }
        $media = null;
        if ($choices && $uploadUrl && !$multipleSources) {
            $roles = $this->media->roles();
            if (in_array('image', $roles, true)) {
                $media = [
                    'url' => $uploadUrl,
                    'reference' => $this->media->reference(
                        $attributeSet,
                        $productId ?: (int) ($edit ? $this->locator->getProduct()->getId() : 0)
                    ),
                    'roles' => $roles,
                ];
            }
        }

        $sourceScope = null;
        if ($choices && $multipleSources) {
            $product = $this->locator->getProduct();
            if (!$product instanceof Product || (int) $product->getAttributeSetId() !== $attributeSet
                || $expand !== (bool) $product->getId() || !($sourceScope = $this->sources->prepare($product, $choices))
            ) {
                return [];
            }
        }

        $expansion = $sourceScope['expansion'] ?? $expansion;
        $optionUrl = !$multipleSources && $this->authorization->isAllowed('Magento_Catalog::attributes_attributes')
            ? $this->url->getUrl('catalog/product_attribute/createOptions') : null;
        if ($edit && !$optionUrl) {
            $choices = array_values(
                array_filter($choices, static fn (array $choice): bool => (bool) $choice['options'])
            );
        }
        return $choices ? [
            'attributeSet' => $attributeSet,
            'conversionProof' => $proof,
            'media' => $media,
            'inventory' => $sourceScope ? ['picker' => $sourcePicker, 'proof' => $sourceScope['proof']] : null,
            'expansion' => $expansion ? array_diff_key($expansion, ['attributes' => true]) : null,
            'edit' => $edit ? ['current' => $edit['current']] + $this->attributeSetChooser($attributeSet) : null,
            'attributes' => $expansion['attributes'] ?? $choices,
            // Magento's wizard offers "Create New Value" for attributes its attribute list allows, to staff who manage
            // attributes. A new value changes the choices the multi-source proof was issued for, so not there.
            'optionUrl' => $optionUrl,
            // "Create New Attribute" in Magento's wizard step one: its popup form, posted as the popup posts it.
            'newAttribute' => $edit && $optionUrl ? $this->newAttribute() : null,
            'skuLimit' => Sku::SKU_MAX_LENGTH,
            'variantLimit' => Configurations::VARIANT_LIMIT,
            'variantWarning' => Configurations::VARIANT_WARNING,
        ] : [];
    }

    /**
     * Where the native "New option" posts: Magento's attribute validate and save, with the parameters of the popup its
     * wizard opens (catalog/product_attribute/new, product_tab variations, popup). Saved, Magento redirects to
     * catalog/product/addAttribute, which hands the new attribute back (hyva_admin_variations asks for it as data).
     *
     * @return array{validate:string,save:string,stores:int[]}
     */
    private function newAttribute(): array
    {
        $params = ['store' => 0, 'product_tab' => 'variations', 'popup' => 1];
        $stores = [];
        foreach ($this->stores->getStores(true) as $store) {
            $stores[] = (int) $store->getId();
        }
        sort($stores);
        return [
            'validate' => $this->url->getUrl(
                'catalog/product_attribute/validate',
                $params + ['_query' => ['isAjax' => 'true']]
            ),
            'save' => $this->url->getUrl('catalog/product_attribute/save', $params + ['hyva_admin_variations' => 1]),
            'stores' => $stores,
        ];
    }

    /**
     * Magento's "Choose Affected Attribute Set" for options outside the product's attribute set.
     *
     * Such an option goes into this set, a new set based on it (created as Magento's chooser creates it, before the
     * save), or another existing set.
     *
     * @param int $attributeSet
     * @return array{attributeSets:array,setName:string,createSetUrl:string|null}
     */
    private function attributeSetChooser(int $attributeSet): array
    {
        $sets = [];
        foreach ($this->attributeSets->toOptionArray() as $option) {
            $sets[] = ['value' => (int) $option['value'], 'label' => (string) $option['label']];
        }
        return [
            'attributeSets' => $sets,
            'setName' => (string) (array_column($sets, 'label', 'value')[$attributeSet] ?? ''),
            'createSetUrl' => $this->authorization->isAllowed('Magento_Catalog::sets')
                ? $this->url->getUrl('catalog/product_set/save') : null,
        ];
    }
}
