<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Category;

use Magento\Framework\App\Request\Http;

class DraftContext
{
    public const SUBMIT = 'hyva_admin_category_form';
    public const RETRY = 'hyva_admin_category_retry';
    public const RESET = 'hyva_admin_category_reset';

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared category draft value helper.
    public static function fromPost(array $post): ?array
    {
        $parent = $post['parent'] ?? null;
        return self::target(
            $post['store_id'] ?? null,
            $post['entity_id'] ?? null,
            in_array($parent, ['', 0, '0'], true) ? null : $parent
        );
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared category draft value helper.
    public static function fromRequest(Http $request): ?array
    {
        if (!$request->isGet() || $request->isAjax()) {
            return null;
        }

        return self::target($request->getParam('store', 0), $request->getParam('id'), $request->getParam('parent'));
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared category draft value helper.
    public static function route(array $target): string
    {
        return 'catalog/category/' . (isset($target['id']) ? 'edit' : 'add');
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared category draft value helper.
    public static function key(array $target): string
    {
        $category = isset($target['id']) ? 'id_' . $target['id'] : 'parent_' . $target['parent'];
        return 'hyva_admin_category_draft_' . $category . '_' . $target['store'];
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared category draft value helper.
    public static function token(Http $request, string $name): ?string
    {
        $token = $request->getQuery($name);
        return is_string($token) && preg_match('/\A[a-f0-9]{32}\z/', $token) ? $token : null;
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared category draft value helper.
    private static function target(mixed $store, mixed $id, mixed $parent): ?array
    {
        $storeId = self::id($store, 0);
        if ($storeId === false || ($id === null) === ($parent === null)) {
            return null;
        }
        if ($id !== null) {
            $categoryId = self::id($id, 2);
            return $categoryId === false ? null : ['id' => $categoryId, 'store' => $storeId];
        }
        $parentId = self::id($parent, 1);
        return $parentId === false || $storeId !== 0 ? null : ['parent' => $parentId, 'store' => 0];
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared category draft value helper.
    private static function id(mixed $value, int $min): int|false
    {
        return is_string($value) || is_int($value)
            ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min]])
            : false;
    }
}
