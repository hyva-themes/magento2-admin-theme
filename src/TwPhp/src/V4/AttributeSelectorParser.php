<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\V4\Utils\JsString;

/** Port of `attribute-selector-parser.ts`. */
final class AttributeSelectorParser
{
    private static function code(string $s, int $i): int
    {
        return $i >= 0 && $i < strlen($s) ? ord($s[$i]) : -1;
    }

    /**
     * @return array{attribute:string,operator:?string,quote:?string,value:?string,sensitivity:?string}|null
     */
    public static function parse(string $input): ?array
    {
        $len = strlen($input);
        // Must start with `[` and end with `]`
        if ($len === 0 || $input[0] !== '[' || $input[$len - 1] !== ']') {
            return null;
        }

        $i = 1;
        $end = $len - 1;

        // Skip whitespace, e.g.: [   data-foo]
        while (self::isAsciiWhitespace(self::code($input, $i))) {
            $i++;
        }

        // Attribute name, e.g.: [data-foo]
        $start = $i;
        for (; $i < $end; $i++) {
            $c = ord($input[$i]);
            if ($c === 92) { // skip escaped character
                $i++;
                continue;
            }
            if ($c >= 65 && $c <= 90) {
                continue;
            }
            if ($c >= 97 && $c <= 122) {
                continue;
            }
            if ($c >= 48 && $c <= 57) {
                continue;
            }
            if ($c === 45 || $c === 95) {
                continue;
            }
            // Non-ASCII code points are valid in a CSS ident, e.g.: `[data-état]` (UTF-8 bytes are all >= 128)
            if ($c >= 128) {
                continue;
            }
            break;
        }

        // Must have at least one character in the attribute name
        if ($start === $i) {
            return null;
        }
        $attribute = JsString::slice($input, $start, $i);

        while (self::isAsciiWhitespace(self::code($input, $i))) {
            $i++;
        }

        // At the end, e.g.: `[data-foo]`
        if ($i === $end) {
            return ['attribute' => $attribute, 'operator' => null, 'quote' => null, 'value' => null, 'sensitivity' => null];
        }

        // Operator, e.g.: [data-foo*=value]
        $c = self::code($input, $i);
        if ($c === 61) {
            $operator = '=';
            $i++;
        } elseif (
            ($c === 126 || $c === 124 || $c === 94 || $c === 36 || $c === 42)
            && self::code($input, $i + 1) === 61
        ) {
            $operator = $input[$i] . '=';
            $i += 2;
        } else {
            return null; // Invalid operator
        }

        while (self::isAsciiWhitespace(self::code($input, $i))) {
            $i++;
        }

        // An operator without a value is invalid, e.g.: `[data-foo*=]`
        if ($i === $end) {
            return null;
        }

        // Value
        $quote = null;
        $c = self::code($input, $i);
        if ($c === 39 || $c === 34) {
            $quote = $input[$i];
            $i++;

            $start = $i;
            for ($j = $i; $j < $end; $j++) {
                $current = ord($input[$j]);
                if ($current === $c) { // found ending quote
                    $i = $j + 1;
                } elseif ($current === 92) { // skip escaped character
                    $j++;
                }
            }

            $value = JsString::slice($input, $start, $i - 1);
        } else {
            $start = $i;
            while ($i < $end && !self::isAsciiWhitespace(ord($input[$i]))) {
                $i++;
            }
            $value = JsString::slice($input, $start, $i);
        }

        while (self::isAsciiWhitespace(self::code($input, $i))) {
            $i++;
        }

        // At the end, e.g.: `[data-foo=value]`
        if ($i === $end) {
            return ['attribute' => $attribute, 'operator' => $operator, 'quote' => $quote, 'value' => $value, 'sensitivity' => null];
        }

        // Sensitivity, e.g.: [data-foo=value i]
        switch (self::code($input, $i)) {
            case 105:
            case 73:
                $sensitivity = 'i';
                $i++;
                break;
            case 115:
            case 83:
                $sensitivity = 's';
                $i++;
                break;
            default:
                return null; // Invalid sensitivity
        }

        while (self::isAsciiWhitespace(self::code($input, $i))) {
            $i++;
        }

        // Anything after the sensitivity is invalid, e.g.: [data-foo=value iX]
        if ($i !== $end) {
            return null;
        }

        return ['attribute' => $attribute, 'operator' => $operator, 'quote' => $quote, 'value' => $value, 'sensitivity' => $sensitivity];
    }

    private static function isAsciiWhitespace(int $code): bool
    {
        return $code === 32 || $code === 9 || $code === 10 || $code === 13;
    }
}
