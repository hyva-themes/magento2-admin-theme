<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\UserSettings;

/**
 * JSON Merge Patch (RFC 7396) on decoded arrays: null removes a key, objects merge, anything else replaces.
 * A list (or a scalar) in the patch replaces the target's value whole; an empty array counts as an empty object.
 */
class MergePatch
{
    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Pure JSON merge patch helper.
    public static function apply(mixed $target, mixed $patch): mixed
    {
        if (!self::isObject($patch)) {
            return $patch;
        }
        $target = self::isObject($target) ? $target : [];
        foreach ($patch as $key => $value) {
            if ($value === null) {
                unset($target[$key]);
            } else {
                $target[$key] = self::apply($target[$key] ?? null, $value);
            }
        }

        return $target;
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Pure JSON merge patch helper.
    private static function isObject(mixed $value): bool
    {
        return is_array($value) && ($value === [] || !array_is_list($value));
    }
}
