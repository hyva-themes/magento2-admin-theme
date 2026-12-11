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
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\InventoryCatalogApi\Model\IsSingleSourceModeInterface;

class ConfigurableGeneration implements ArgumentInterface
{
    public function __construct(
        private readonly ConfigurableGenerationChoices $choices,
        private readonly GeneratedVariationSources $sources,
        private readonly AuthorizationInterface $authorization,
        private readonly IsSingleSourceModeInterface $inventoryMode,
        private readonly LocatorInterface $locator,
        private readonly ConfigurableConversion $conversion,
        private readonly VariationMediaStage $media,
        private readonly ConfigurableExpansion $expansion,
        private readonly UrlInterface $url
    ) {
    }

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
                || (int) $product->getAttributeSetId() !== $attributeSet || !($proof = $this->conversion->prepare($product))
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
        return $choices ? [
            'attributeSet' => $attributeSet,
            'conversionProof' => $proof,
            'media' => $media,
            'inventory' => $sourceScope ? ['picker' => $sourcePicker, 'proof' => $sourceScope['proof']] : null,
            'expansion' => $expansion ? array_diff_key($expansion, ['attributes' => true]) : null,
            'edit' => $edit ? ['current' => $edit['current']] : null,
            'attributes' => $expansion['attributes'] ?? $choices,
            // Magento's wizard offers "Create New Value" for attributes its attribute list allows, to staff who manage
            // attributes. A new value changes the choices the multi-source proof was issued for, so not there.
            'optionUrl' => !$multipleSources && $this->authorization->isAllowed('Magento_Catalog::attributes_attributes')
                ? $this->url->getUrl('catalog/product_attribute/createOptions') : null,
            'skuLimit' => Sku::SKU_MAX_LENGTH,
            'variantLimit' => Configurations::VARIANT_LIMIT,
            'variantWarning' => Configurations::VARIANT_WARNING,
        ] : [];
    }
}
