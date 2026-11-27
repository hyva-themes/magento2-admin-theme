<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Product\Translator\FixedProductTax;
use Magento\Catalog\Controller\Adminhtml\Product\Initialization\Helper;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\LocalizedException;
use Magento\Weee\Model\Attribute\Backend\Weee\Tax;

class ScopedFixedTaxSave
{
    public function __construct(private readonly Http $request, private readonly FixedProductTax $tax)
    {
    }

    public function aroundInitialize(Helper $subject, callable $proceed, Product $product): Product
    {
        if ($this->request->getFullActionName() !== 'catalog_product_save') {
            return $proceed($product);
        }

        $token = $this->request->getPostValue(FixedProductTax::MARKER);
        $start = $this->request->getPostValue(FixedProductTax::START);
        if ($start === null && $token === null) {
            return $proceed($product);
        }
        if ($start !== null && ($start !== '1' || $this->request->getPostValue(FixedProductTax::END) !== '1')) {
            throw new LocalizedException(__('Some product values are missing. Reload the product and try again.'));
        }
        if ($token === null) {
            $initialized = $proceed($product);
            foreach ($this->tax->attributes($initialized) as $attribute) {
                if ((int) $initialized->getStoreId() !== 0 || $attribute->getBackendModel() !== Tax::class) {
                    throw $this->changed();
                }
                $attribute->getBackend()->validate($initialized);
            }
            return $initialized;
        }

        $attributes = $this->tax->attributes($product);
        $store = (int) $product->getStoreId();
        $type = $product->getTypeId();
        $fields = $this->request->getPostValue('product');
        $defaults = $this->request->getPostValue('use_default', []);
        if (!is_string($token) || !$this->tax->matchesToken($product, $token) || $product->isReadonly()
            || !(int) $product->getId() || (int) $this->request->getParam('id') !== (int) $product->getId()
            || $store <= 0 || (int) $this->request->getParam('store') !== $store
            || !in_array($store, $product->getStoreIds(), false) || $type !== $product->getOrigData('type_id')
            || (int) $product->getAttributeSetId() !== (int) $product->getOrigData('attribute_set_id')
            || !is_array($fields) || !is_array($defaults) || array_key_exists('type_id', $fields) || !$attributes
        ) {
            throw $this->changed();
        }

        $rows = [];
        foreach ($attributes as $name => $attribute) {
            if ($attribute->getBackendModel() !== Tax::class
                || array_key_exists($name, $fields) || array_key_exists($name, $defaults)
                || !is_array($product->getData($name))
            ) {
                throw $this->changed();
            }
            $rows[$name] = $product->getData($name);
        }

        $initialized = $proceed($product);
        if ($initialized !== $product || $initialized->getTypeId() !== $type || (int) $initialized->getStoreId() !== $store
            || !$this->tax->matchesToken($initialized, $token)
            || array_keys($this->tax->attributes($initialized)) !== array_keys($rows)
        ) {
            throw $this->changed();
        }

        foreach ($rows as $name => $value) {
            if ($initialized->getData($name) !== []) {
                throw $this->changed();
            }
            // The WEEE backend treats omitted rows as removal. Keep the freshly loaded values.
            $initialized->setOrigData($name, $value);
            $initialized->setData($name, $value);
        }
        return $initialized;
    }

    private function changed(): LocalizedException
    {
        return new LocalizedException(__('The fixed product tax editor changed. Reload the product before saving.'));
    }
}
