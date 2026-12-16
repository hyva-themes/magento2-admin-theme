<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Bundle\Ui\DataProvider\Product\Form\Modifier\BundlePanel;
use Magento\Catalog\Model\Product;
use Magento\ConfigurableProduct\Ui\DataProvider\Product\Form\Modifier\ConfigurablePanel;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\GroupedProduct\Ui\DataProvider\Product\Form\Modifier\Grouped as GroupedModifier;

class ScopedComposite
{
    // Product type codes must be usable even when the module declaring the type is absent.
    public const GROUPED = 'grouped';
    public const BUNDLE = 'bundle';
    public const CONFIGURABLE = 'configurable';
    public const TYPES = [self::GROUPED, self::BUNDLE, self::CONFIGURABLE];
    public const MARKER = 'hyva_admin_scoped_composite';
    public const GROUPED_MARKER = 'hyva_admin_scoped_grouped_links';

    public function __construct(private readonly ScopedSaveToken $tokens)
    {
    }

    public function prepare(Product $product, UiComponentInterface $form, array $source): ?array
    {
        $stock = match ($product->getTypeId()) {
            self::GROUPED => class_exists(GroupedModifier::class) && $this->isGrouped($form, $source),
            self::BUNDLE => class_exists(BundlePanel::class) && $this->isBundle($form, $source),
            self::CONFIGURABLE => class_exists(ConfigurablePanel::class) && $this->isConfigurable($form, $source),
            default => false,
        };
        if (!$stock) {
            return null;
        }

        $marker = $product->getTypeId() === self::GROUPED ? self::GROUPED_MARKER : self::MARKER;
        return [$marker => $this->tokens->issue($product, $this->purpose($product, $marker))];
    }

    public function matches(Product $product, string $marker, string $token): bool
    {
        $expected = $product->getTypeId() === self::GROUPED ? self::GROUPED_MARKER : self::MARKER;
        return $marker === $expected && in_array($product->getTypeId(), self::TYPES, true)
            && $this->tokens->matches($product, $this->purpose($product, $marker), $token);
    }

    private function purpose(Product $product, string $marker): string
    {
        return $marker === self::GROUPED_MARKER ? $marker : $marker . ':' . $product->getTypeId();
    }

    private function isGrouped(UiComponentInterface $form, array $source): bool
    {
        $group = $form->getComponent(GroupedModifier::GROUP_GROUPED)?->getComponent(GroupedModifier::LINK_TYPE);
        return $group?->getData('config/component') === 'Magento_GroupedProduct/js/grouped-product-grid'
            && $group->getData('config/dataScope') === 'data.links'
            && is_array($source['links'][GroupedModifier::LINK_TYPE] ?? null);
    }

    private function isBundle(UiComponentInterface $form, array $source): bool
    {
        $code = BundlePanel::CODE_BUNDLE_OPTIONS;
        $options = $form->getComponent(BundlePanel::CODE_BUNDLE_DATA)?->getComponent($code);
        $selections = $options?->getComponent('record')?->getComponent('product_bundle_container')
            ?->getComponent('bundle_selections');
        return $options?->getData('config/component') === 'Magento_Bundle/js/components/bundle-dynamic-rows'
            && $options->getData('config/dataScope') === 'data.bundle_options'
            && $selections?->getData('config/component') === 'Magento_Bundle/js/components/bundle-dynamic-rows-grid'
            && is_array($source[$code][$code] ?? null);
    }

    private function isConfigurable(UiComponentInterface $form, array $source): bool
    {
        $matrix = $form->getComponent(ConfigurablePanel::GROUP_CONFIGURABLE)
            ?->getComponent(ConfigurablePanel::CONFIGURABLE_MATRIX);
        return in_array($matrix?->getData('config/component'), [
            'Magento_ConfigurableProduct/js/components/dynamic-rows-configurable',
            'Magento_InventoryConfigurableProductAdminUi/js/components/dynamic-rows-configurable',
        ], true)
            && is_array($source[ConfigurablePanel::CONFIGURABLE_MATRIX] ?? null)
            && is_array($source['attributes'] ?? null) && $source['attributes']
            && is_array($source['product']['configurable_attributes_data'] ?? null);
    }
}
