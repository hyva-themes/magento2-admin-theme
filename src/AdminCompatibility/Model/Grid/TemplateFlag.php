<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Framework\Phrase;

/**
 * Magento's "__disableTmpl" key on a grid action, or on its confirm or post data.
 *
 * Magento's grid evaluates `${ }` in an action's strings against the row (mage/utils/template.js) unless the key turns
 * that off: `true` for every string of that object, or `['label' => true]` for one. It covers only the object it is on,
 * not a nested confirm or data object. Magento's data provider sanitizer adds it for every string that contains `${`.
 * The native grid prints and posts strings as they are, so the key can go wherever it leaves no string templated.
 */
class TemplateFlag
{
    public const KEY = '__disableTmpl';

    /**
     * The object without the key, or null when Magento would still evaluate one of its strings.
     *
     * @param array $node An action or its confirm.
     * @return array|null
     */
    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Stateless check shared by row and mass actions.
    public static function strip(array $node): ?array
    {
        if (!array_key_exists(self::KEY, $node)) {
            return $node;
        }
        $flag = $node[self::KEY];
        unset($node[self::KEY]);
        if (!is_bool($flag) && !is_array($flag)) {
            return null;
        }
        foreach ($node as $key => $value) {
            // A number in the map only limits how often Magento renders the string; false renders it.
            // Magento's own test (isTemplate in mage/utils/template.js): "${" outside the "${{" it never evaluates.
            $text = is_string($value) || $value instanceof Phrase ? (string) $value : '';
            if (str_contains($text, '${') && !str_contains($text, '${{')
                && $flag !== true && (!is_array($flag) || ($flag[$key] ?? null) !== true)
            ) {
                return null;
            }
        }
        return $node;
    }
}
