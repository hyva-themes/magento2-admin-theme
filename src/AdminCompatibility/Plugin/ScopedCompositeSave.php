<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Product\ScopedBundleTitles;
use Hyva\AdminCompatibility\Model\Product\ScopedComposite;
use Magento\Bundle\Model\Product\Type as Bundle;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Controller\Adminhtml\Product\Initialization\Helper;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Link\SaveHandler;
use Magento\Catalog\Model\Product\TypeTransitionManager;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\LocalizedException;

class ScopedCompositeSave
{
    private const RELATION_PARAMS = [
        'links' => true, 'attributes' => true, 'bundle_options' => true, 'affect_bundle_product_selections' => true,
        'affect_configurable_product_attributes' => true, 'associated_product_ids_serialized' => true,
        'configurable-matrix-serialized' => true, 'new-variations-attribute-set-id' => true,
    ];
    private const RELATION_FIELDS = [
        'type_id' => true, 'associated_product_ids' => true, 'product_links' => true,
        'bundle_options_data' => true, 'bundle_selections_data' => true, 'bundle_product_options' => true,
        'drop_options' => true, 'can_save_bundle_selections' => true, 'configurable_attributes_data' => true,
        'can_save_configurable_attributes' => true, 'configurable_product_options' => true, 'configurable_product_links' => true,
    ];

    private ?Product $preserveFor = null;

    public function __construct(
        private readonly Http $request,
        private readonly ScopedComposite $composite,
        private readonly ScopedBundleTitles $bundleTitles
    ) {
    }

    public function aroundInitialize(Helper $helper, callable $proceed, Product $product): Product
    {
        $post = $this->request->getPostValue();
        $markers = array_intersect_key($post, [ScopedComposite::GROUPED_MARKER => true, ScopedComposite::MARKER => true]);
        if ($this->request->getFullActionName() !== 'catalog_product_save' || !$markers) {
            return $proceed($product);
        }

        $marker = array_key_first($markers);
        $fields = $post['product'] ?? null;
        $store = (int) $product->getStoreId();
        $type = $product->getTypeId();
        if (count($markers) !== 1 || !is_string($markers[$marker]) || !is_array($fields)
            || !$product->getId() || $store <= 0 || $product->isReadonly()
            || $type !== $product->getOrigData('type_id')
            || (int) $product->getAttributeSetId() !== (int) $product->getOrigData('attribute_set_id')
            || (int) $this->request->getParam('id') !== (int) $product->getId()
            || (int) $this->request->getParam('store') !== $store || !in_array($store, $product->getStoreIds(), false)
            || array_intersect_key($this->request->getParams(), self::RELATION_PARAMS)
            || array_intersect_key($fields, self::RELATION_FIELDS)
            || !$this->composite->matches($product, $marker, $markers[$marker])
        ) {
            throw new LocalizedException(__('The scoped product editor changed. Reload the product before saving.'));
        }

        $initialized = $proceed($product);
        if ($initialized !== $product || $product->getTypeId() !== $type || (int) $product->getStoreId() !== $store
            || !$this->composite->matches($product, $marker, $markers[$marker])
        ) {
            throw new LocalizedException(__('The scoped product editor changed. Reload the product before saving.'));
        }

        $product->setProductLinks(null);
        $extension = $product->getExtensionAttributes();
        if ($type === Bundle::TYPE_CODE) {
            // The stock initializer marks omitted bundle options for deletion.
            $extension->setBundleProductOptions(null);
            $product->setDropOptions(false);
        } elseif ($type === Configurable::TYPE_CODE) {
            $extension->setConfigurableProductOptions(null);
            $extension->setConfigurableProductLinks(null);
        }
        if (array_key_exists(ScopedBundleTitles::FIELD, $post)) {
            $this->bundleTitles->stage($product, $post[ScopedBundleTitles::FIELD], $post[ScopedBundleTitles::PROOF] ?? null);
        }
        $this->preserveFor = $product;

        return $product;
    }

    public function aroundExecute(SaveHandler $handler, callable $proceed, string $entityType, ProductInterface $product): ProductInterface
    {
        return $this->preserveFor === $product ? $product : $proceed($entityType, $product);
    }

    public function aroundProcessProduct(TypeTransitionManager $manager, callable $proceed, Product $product): void
    {
        if ($this->preserveFor !== $product || $product->getTypeId() !== Configurable::TYPE_CODE) {
            $proceed($product);
        }
    }
}
