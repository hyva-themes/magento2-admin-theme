<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Magento\Catalog\Model\Product;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;

final class ProductFrame
{
    public const PARAM = 'hyva_admin_product_frame';
    public const WORKSPACE_PARAM = 'hyva_admin_product_workspace';

    public static function getRoute(Product $product): array
    {
        $store = ['store' => $product->getStoreId()];
        if ($product->getId()) {
            return ['catalog/product/edit', ['id' => $product->getId()] + $store];
        }

        return ['catalog/product/new', [
            'set' => $product->getAttributeSetId(),
            'type' => $product->getTypeId(),
        ] + $store];
    }

    public static function isRequested(RequestInterface $request): bool
    {
        return in_array($request->getParam(self::PARAM), ['1', 1], true)
            || ($request instanceof Http && $request->getHeader('Sec-Fetch-Dest') === 'iframe');
    }
}
