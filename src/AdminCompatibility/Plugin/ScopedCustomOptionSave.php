<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Product\ScopedCustomOptions;
use Magento\Catalog\Controller\Adminhtml\Product\Initialization\Helper;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Ui\DataProvider\Product\Form\Modifier\CustomOptions;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\LocalizedException;

class ScopedCustomOptionSave
{
    public function __construct(private readonly Http $request, private readonly ScopedCustomOptions $options)
    {
    }

    public function beforeInitializeFromData(Helper $subject, Product $product, array $fields): ?array
    {
        $token = $this->request->getPostValue(ScopedCustomOptions::TOKEN);
        if ($this->request->getFullActionName() !== 'catalog_product_save' || $token === null) {
            return null;
        }
        if (!is_string($token) || (int) $this->request->getParam('id') !== (int) $product->getId()
            || (int) $this->request->getParam('store') !== (int) $product->getStoreId()
            || (int) $product->getAttributeSetId() !== (int) $product->getOrigData('attribute_set_id')
            || (int) ($fields['attribute_set_id'] ?? 0) !== (int) $product->getAttributeSetId()
            || array_key_exists('type_id', $fields) || array_key_exists(CustomOptions::FIELD_ENABLE, $fields)
        ) {
            throw new LocalizedException(__('The custom options changed. Reload the product before saving.'));
        }

        $fields[CustomOptions::GRID_OPTIONS_NAME] = $this->options->forSave(
            $product,
            $token,
            $fields[CustomOptions::GRID_OPTIONS_NAME] ?? [],
            $this->request->getPostValue('options_use_default', [])
        );
        $fields[CustomOptions::FIELD_ENABLE] = '1';
        return [$product, $fields];
    }
}
