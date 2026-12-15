<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

/**
 * The provider values a native form shows no field for, posted as Magento's UI form posts them.
 *
 * Magento's form posts its whole data source with each save, so a module whose modifier or provider plugin adds a
 * value without a visible field gets it back in the request. A native page posts its fields and hidden inputs; this
 * adds the rest of the record as hidden inputs, flattened the way Magento's form client serializes it:
 * arrays become name[key] pairs, true and false become "true" and "false", null and empty arrays are left out.
 *
 * A unit of the record (a top-level key, or a key below a scope such as product[...]) that the page posts in any
 * form is left to the page, so a rendered field always wins over the provider value.
 */
class ProviderRemainder
{
    public const MAX_DEPTH = 8;

    /**
     * @param array $data The provider data in the shape Magento's form posts it: top-level keys are request names.
     * @param array<string,mixed> $posted Names the native page posts, as keys: fields, hidden inputs and the prefixes
     *     of structures it builds in the browser.
     * @param list<string> $scopes Top-level keys whose children are units of their own, such as "product".
     * @param list<string> $skip Units the page handles in another way, such as "product[stock_data]".
     * @return array<string,string>|null Request name => value, or null when a value cannot be posted as a form field.
     */
    public function inputs(array $data, array $posted, array $scopes = [], array $skip = []): ?array
    {
        $handled = [];
        foreach (array_keys($posted) as $name) {
            $name = (string) $name;
            $handled[$name] = true;
            // links[related][0][id] handles the unit links, and product[stock_data][qty] the unit product[stock_data].
            if (preg_match('/\A([^\[\]]+)(\[[^\[\]]*\])?/', $name, $match)) {
                $handled[$match[1]] = true;
                $handled[$match[0]] = true;
            }
        }
        $handled += array_fill_keys($skip, true);

        $inputs = [];
        foreach ($data as $key => $value) {
            $key = (string) $key;
            if (!$this->isKey($key)) {
                return null;
            }
            if (in_array($key, $scopes, true) && is_array($value)) {
                foreach ($value as $child => $childValue) {
                    $child = (string) $child;
                    if (!$this->isKey($child)) {
                        return null;
                    }
                    $unit = $key . '[' . $child . ']';
                    if (!isset($handled[$unit]) && !$this->add($inputs, $unit, $childValue, 1)) {
                        return null;
                    }
                }
                continue;
            }
            if (!isset($handled[$key]) && !$this->add($inputs, $key, $value, 0)) {
                return null;
            }
        }

        return $inputs;
    }

    private function add(array &$inputs, string $name, mixed $value, int $depth): bool
    {
        if ($value === null) {
            return true;
        }
        if (is_array($value)) {
            if ($depth >= self::MAX_DEPTH) {
                return false;
            }
            foreach ($value as $key => $item) {
                if (!$this->isKey((string) $key) || !$this->add($inputs, $name . '[' . $key . ']', $item, $depth + 1)) {
                    return false;
                }
            }
            return true;
        }
        if (is_bool($value)) {
            $inputs[$name] = $value ? 'true' : 'false';
            return true;
        }
        if (is_int($value) || is_float($value) || is_string($value)) {
            $inputs[$name] = (string) $value;
            return true;
        }
        // An object or resource has no form representation.
        return false;
    }

    private function isKey(string $key): bool
    {
        return $key !== '' && strpbrk($key, "[]\0") === false;
    }
}
