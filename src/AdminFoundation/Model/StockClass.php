<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model;

/**
 * Tells whether an object is exactly one of Magento's own classes (or its generated interceptor), so a native page can
 * decline when another module replaced the class through a preference or a layout argument.
 */
class StockClass
{
    // phpcs:ignore Magento2.Functions.StaticFunction -- Shared stateless helper.
    public static function is(mixed $object, string $class): bool
    {
        if (!is_object($object)) {
            return false;
        }
        $actual = $object::class;
        return $actual === $class || $actual === $class . '\\Interceptor';
    }

    /**
     * The class an object was configured as: its own class, or the intercepted class for a generated interceptor.
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Shared stateless helper.
    public static function of(object $object): string
    {
        return str_ends_with($object::class, '\\Interceptor')
            ? (get_parent_class($object) ?: $object::class)
            : $object::class;
    }
}
