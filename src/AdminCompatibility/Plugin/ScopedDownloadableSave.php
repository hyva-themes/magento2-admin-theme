<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Product\ScopedDownloadable;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\TypeTransitionManager;
use Magento\Downloadable\Model\Link\UpdateHandler;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\LocalizedException;

class ScopedDownloadableSave
{
    public function __construct(private readonly Http $request, private readonly ScopedDownloadable $downloads)
    {
    }

    public function aroundProcessProduct(TypeTransitionManager $manager, callable $proceed, Product $product): void
    {
        $token = $this->request->getPostValue(ScopedDownloadable::TOKEN);
        if ($this->request->getFullActionName() !== 'catalog_product_save' || $token === null) {
            $proceed($product);
            return;
        }

        if (!is_string($token) || !$this->downloads->appliesTo($product) || $product->isReadonly()
            || (int) $this->request->getParam('id') !== (int) $product->getId()
            || (int) $this->request->getParam('store') !== (int) $product->getStoreId()
            || !in_array((int) $product->getStoreId(), $product->getStoreIds(), false)
            || $product->getOrigData('type_id') !== $product->getTypeId() || $product->getDownloadableData()
            || (string) $product->getData('product_has_weight') !== '0'
            || $this->request->getParam('attributes')
            || array_key_exists('downloadable', $this->request->getPostValue())
            || !$this->downloads->matches($product, $token)
        ) {
            throw new LocalizedException(__('The downloadable product editor changed. Reload the product before saving.'));
        }

        $this->downloads->stageFields(
            $product,
            $this->request->getPostValue(ScopedDownloadable::TITLE_TOKEN),
            $this->request->getPostValue(ScopedDownloadable::TITLES)
        );

        // Retain the type without replaying link or sample writes.
        $extension = $product->getExtensionAttributes();
        $extension->setDownloadableProductLinks([]);
        $extension->setDownloadableProductSamples([]);
    }

    public function beforeExecute(UpdateHandler $subject, mixed $entity): void
    {
        if ($entity instanceof Product) {
            $this->downloads->saveFields($entity);
        }
    }
}
