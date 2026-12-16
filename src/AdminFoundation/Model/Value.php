<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model;

use Magento\Framework\Phrase;

/**
 * Checks for values read from requests, posted data and component configuration.
 */
class Value
{
    /**
     * A record id given as an integer or a string of digits; zero only when $allowZero is set. Null for anything else.
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Shared stateless helper.
    public static function id(mixed $value, bool $allowZero = false): ?int
    {
        if ((!is_int($value) && !is_string($value)) || !ctype_digit((string) $value)) {
            return null;
        }
        $id = (int) $value;
        return $id > 0 || ($allowZero && $id === 0) ? $id : null;
    }

    /**
     * A label or text value: a string or a translatable phrase.
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Shared stateless helper.
    public static function isText(mixed $value): bool
    {
        return is_string($value) || $value instanceof Phrase;
    }
}
