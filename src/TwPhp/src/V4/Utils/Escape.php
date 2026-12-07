<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Utils;

/** Port of `utils/escape.ts`. */
final class Escape
{
    // https://drafts.csswg.org/cssom/#serialize-an-identifier
    public static function escape(string $value): string
    {
        $length = strlen($value);
        $firstCodeUnit = $length > 0 ? ord($value[0]) : -1;

        if ($length === 1 && $firstCodeUnit === 0x2d) {
            return '\\' . $value;
        }

        $result = '';
        for ($index = 0; $index < $length; $index++) {
            $codeUnit = ord($value[$index]);

            if ($codeUnit === 0) {
                $result .= "\u{FFFD}";
                continue;
            }

            if (
                ($codeUnit >= 0x01 && $codeUnit <= 0x1f)
                || $codeUnit === 0x7f
                || ($index === 0 && $codeUnit >= 0x30 && $codeUnit <= 0x39)
                || ($index === 1 && $codeUnit >= 0x30 && $codeUnit <= 0x39 && $firstCodeUnit === 0x2d)
            ) {
                $result .= '\\' . dechex($codeUnit) . ' ';
                continue;
            }

            if (
                $codeUnit >= 0x80
                || $codeUnit === 0x2d
                || $codeUnit === 0x5f
                || ($codeUnit >= 0x30 && $codeUnit <= 0x39)
                || ($codeUnit >= 0x41 && $codeUnit <= 0x5a)
                || ($codeUnit >= 0x61 && $codeUnit <= 0x7a)
            ) {
                $result .= $value[$index];
                continue;
            }

            $result .= '\\' . $value[$index];
        }

        return $result;
    }

    public static function unescape(string $escaped): string
    {
        return (string) preg_replace_callback('/\\\\([\dA-Fa-f]{1,6}[\t\n\f\r ]?|[\S\s])/', static function (array $m): string {
            $match = $m[0];
            if (strlen($match) > 2) {
                $cp = (int) hexdec(trim(substr($match, 1), " \t\n\f\r"));
                // Invalid code points (https://infra.spec.whatwg.org/#code-point) and surrogates become U+FFFD
                if ($cp === 0 || $cp > 0x10FFFF || ($cp >= 0xD800 && $cp <= 0xDFFF)) {
                    return "\u{FFFD}";
                }
                if ($cp < 0x80) {
                    return chr($cp);
                }
                if ($cp < 0x800) {
                    return chr(0xC0 | ($cp >> 6)) . chr(0x80 | ($cp & 0x3F));
                }
                if ($cp < 0x10000) {
                    return chr(0xE0 | ($cp >> 12)) . chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
                }
                return chr(0xF0 | ($cp >> 18)) . chr(0x80 | (($cp >> 12) & 0x3F)) . chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
            }

            return $match[1];
        }, $escaped);
    }
}
