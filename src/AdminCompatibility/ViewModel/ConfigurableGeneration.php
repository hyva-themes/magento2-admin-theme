<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Hyva\AdminCompatibility\Model\Product\ConfigurableConversion;
use Hyva\AdminCompatibility\Model\Product\ConfigurableGenerationChoices;
use Hyva\AdminCompatibility\Model\Product\Configurations;
use Hyva\AdminCompatibility\Model\Product\GeneratedVariationSources;
use Hyva\AdminCompatibility\Model\Product\VariationMediaStage;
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
        private readonly VariationMediaStage $media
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
            || ($multipleSources && ($productId || !$sourcePicker)) || ($expand && !$multipleSources)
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
        $media = null;
        if ($choices && $uploadUrl && !$multipleSources) {
            $roles = $this->media->roles();
            if (in_array('image', $roles, true)) {
                $media = [
                    'url' => $uploadUrl,
                    'reference' => $this->media->reference($attributeSet, $productId),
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

        return $choices ? [
            'attributeSet' => $attributeSet,
            'conversionProof' => $proof,
            'media' => $media,
            'inventory' => $sourceScope ? ['picker' => $sourcePicker, 'proof' => $sourceScope['proof']] : null,
            'expansion' => !empty($sourceScope['expansion']) ? array_diff_key($sourceScope['expansion'], ['attributes' => true]) : null,
            'attributes' => $sourceScope['expansion']['attributes'] ?? $choices,
            'skuLimit' => Sku::SKU_MAX_LENGTH,
            'variantLimit' => Configurations::VARIANT_LIMIT,
        ] : [];
    }
}
