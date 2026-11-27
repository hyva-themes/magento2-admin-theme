<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Magento\Catalog\Model\Category;
use Magento\Framework\App\RequestInterface;

class CategoryFrame
{
    public const PARAM = 'hyva_admin_category_frame';

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- The page builder resolves a category frame link without creating a route model.
    public static function getRoute(Category $category, RequestInterface $request): ?array
    {
        $store = ['store' => $category->getStoreId()];
        if ($category->getId()) {
            return ['catalog/category/edit', ['id' => $category->getId()] + $store];
        }
        $parent = $request->getParam('parent');
        if (!is_scalar($parent) || !ctype_digit((string) $parent) || (int) $parent < Category::TREE_ROOT_ID) {
            return null;
        }

        return ['catalog/category/add', ['parent' => (int) $parent] + $store];
    }
}
