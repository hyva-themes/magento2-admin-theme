<?php

declare(strict_types=1);

namespace Hyva\TwPhp\Util;

use Hyva\TwPhp\V3\Bridge\JsFn;

/** Colour parsing/formatting: a port of Tailwind v3.4's util/color.js and withAlphaVariable.js. */
final class Color
{
    private const VALUE = '(?:\d+|\d*\.\d+)%?';
    private const SEP = '(?:\s*,\s*|\s+)';
    private const ALPHA_SEP = '\s*[,\/]\s*';
    private const CUSTOM_PROPERTY = 'var\(--(?:[^ )]*?)(?:,(?:[^ )]*?|var\(--[^ )]*?\)))?\)';

    private static ?string $rgb = null;
    private static ?string $hsl = null;

    private static function rgbRe(): string
    {
        $p = '(?:' . self::VALUE . '|' . self::CUSTOM_PROPERTY . ')';
        return self::$rgb ??= '~^(rgba?)\(\s*(' . $p . ')(?:' . self::SEP . '(' . $p . '))?(?:' . self::SEP . '(' . $p . '))?(?:' . self::ALPHA_SEP . '(' . $p . '))?\s*\)$~';
    }

    private static function hslRe(): string
    {
        $p = '(?:' . self::VALUE . '|' . self::CUSTOM_PROPERTY . ')';
        return self::$hsl ??= '~^(hsla?)\(\s*((?:' . self::VALUE . ')(?:deg|rad|grad|turn)?|' . self::CUSTOM_PROPERTY . ')(?:' . self::SEP . '(' . $p . '))?(?:' . self::SEP . '(' . $p . '))?(?:' . self::ALPHA_SEP . '(' . $p . '))?\s*\)$~';
    }

    /**
     * @return array{mode:string,color:list<string>,alpha:?string}|null
     */
    public static function parse(string $value, bool $loose = false): ?array
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if ($value === 'transparent') {
            return ['mode' => 'rgb', 'color' => ['0', '0', '0'], 'alpha' => '0'];
        }
        if (isset(ColorNames::RGB[$value])) {
            return ['mode' => 'rgb', 'color' => array_map('strval', ColorNames::RGB[$value]), 'alpha' => null];
        }
        if ($value[0] === '#') {
            $h = (string) substr($value, 1);
            if (preg_match('/^[a-f\d]{3,4}$/i', $h)) {
                $x = '';
                foreach (str_split($h) as $ch) {
                    $x .= $ch . $ch;
                }
                $h = $x;
            }
            if (preg_match('/^([a-f\d]{2})([a-f\d]{2})([a-f\d]{2})([a-f\d]{2})?$/i', $h, $m)) {
                $alpha = isset($m[4]) && $m[4] !== '' ? self::jsNumber(hexdec($m[4]) / 255) : null;
                return [
                    'mode' => 'rgb',
                    'color' => [(string)hexdec($m[1]), (string)hexdec($m[2]), (string)hexdec($m[3])],
                    'alpha' => $alpha,
                ];
            }
        }
        if (!preg_match(self::rgbRe(), $value, $m) && !preg_match(self::hslRe(), $value, $m)) {
            return null;
        }
        $color = array_values(array_filter([$m[2] ?? '', $m[3] ?? '', $m[4] ?? ''], static fn($s) => $s !== ''));
        if (count($color) === 2 && strncmp($color[0], 'var(', strlen('var(')) === 0) {
            return ['mode' => $m[1], 'color' => [$color[0]], 'alpha' => $color[1]];
        }
        if (!$loose && count($color) !== 3) {
            return null;
        }
        if (count($color) < 3) {
            $hasVar = false;
            foreach ($color as $part) {
                if (preg_match('/^var\(.*?\)$/', $part)) {
                    $hasVar = true;
                }
            }
            if (!$hasVar) {
                return null;
            }
        }
        return ['mode' => $m[1], 'color' => $color, 'alpha' => isset($m[5]) && $m[5] !== '' ? $m[5] : null];
    }

    /** JavaScript's Number#toString for the values we need (shortest round-trip form). */
    private static function jsNumber(float $f): string
    {
        $s = json_encode($f);
        return $s === false ? (string)$f : $s;
    }

    /** @param array{mode:string,color:list<string>,alpha:?string} $p */
    public static function format(array $p, ?string $alpha): string
    {
        if ($p['mode'] === 'rgba' || $p['mode'] === 'hsla') {
            return $p['mode'] . '(' . implode(', ', $p['color']) . ($alpha !== null ? ', ' . $alpha : '') . ')';
        }
        return $p['mode'] . '(' . implode(' ', $p['color']) . ($alpha !== null ? ' / ' . $alpha : '') . ')';
    }

    /** Tailwind's `color` arbitrary-value validation. */
    public static function isColor(string $v): bool
    {
        $colors = 0;
        foreach (Str::splitTop($v, '_') as $part) {
            $part = Str::normalize($part);
            if (strncmp($part, 'var(', strlen('var(')) === 0) {
                continue;
            }
            if (self::parse($part, true) !== null) {
                $colors++;
                continue;
            }
            return false;
        }
        return $colors > 0;
    }

    /** withAlphaValue(): null when the colour can't be parsed. */
    public static function withAlphaValue(string $color, string $alpha): ?string
    {
        if (JsFn::isToken($color)) {
            return JsFn::call($color, ['opacityValue' => $alpha]);
        }
        if (strpos($color, '<alpha-value>') !== false) {
            return str_replace('<alpha-value>', $alpha, $color);
        }
        $p = self::parse($color, true);
        return $p === null ? null : self::format($p, $alpha);
    }

    /** Apply an opacity modifier to a colour (unparsable colours are returned unchanged). */
    public static function withModifier(string $color, string $alpha): string
    {
        return self::withAlphaValue($color, $alpha) ?? $color;
    }

    /**
     * Declarations for a colour utility (asColor + withAlphaVariable).
     *
     * With a modifier the colour must be parsable (otherwise the class is invalid → empty array).
     *
     * @param string|list<string> $props
     * @return array<string,string>
     */
    public static function utility($props, string $value, ?string $opacityVar, ?string $modifier): array
    {
        $props = (array)$props;
        $out = [];
        if (JsFn::isToken($value) && $modifier === null) {
            if ($opacityVar !== null) {
                $out[$opacityVar] = '1';
                $v = JsFn::call($value, ['opacityVariable' => $opacityVar, 'opacityValue' => 'var(' . $opacityVar . ')']);
            } else {
                $v = JsFn::call($value, []);
            }
            foreach ($props as $p) {
                $out[$p] = $v;
            }
            return $out;
        }
        if ($modifier !== null) {
            $v = self::withAlphaValue($value, $modifier);
            if ($v === null) {
                return [];
            }
            foreach ($props as $p) {
                $out[$p] = $v;
            }
            return $out;
        }
        if ($opacityVar !== null) {
            if (strpos($value, '<alpha-value>') !== false) {
                $out[$opacityVar] = '1';
                $v = str_replace('<alpha-value>', 'var(' . $opacityVar . ')', $value);
                foreach ($props as $p) {
                    $out[$p] = $v;
                }
                return $out;
            }
            $parsed = self::parse($value);
            if ($parsed !== null && $parsed['alpha'] === null) {
                $out[$opacityVar] = '1';
                $v = self::format($parsed, 'var(' . $opacityVar . ')');
                foreach ($props as $p) {
                    $out[$p] = $v;
                }
                return $out;
            }
        }
        $v = str_replace('<alpha-value>', '1', $value);
        foreach ($props as $p) {
            $out[$p] = $v;
        }
        return $out;
    }

    /**
     * Port of withAlphaVariable(): `{variable: 1, property: color with the variable as alpha}`; colours that can't be
     * parsed (or already have an alpha) are used as they are.
     *
     * @param array{color:string,property:string|list<string>,variable:string} $o
     * @return array<string,string>
     */
    public static function withAlphaVariable(array $o): array
    {
        $props = (array)$o['property'];
        $var = $o['variable'];
        $color = $o['color'];
        $plain = static function () use ($props, $color): array {
            $out = [];
            foreach ($props as $p) {
                $out[$p] = $color;
            }
            return $out;
        };
        if (JsFn::isToken($color)) {
            return self::utility($props, $color, $var, null);
        }
        $parsed = self::parse($color);
        if ($parsed === null || $parsed['alpha'] !== null) {
            return $plain();
        }
        $out = [$var => '1'];
        foreach ($props as $p) {
            $out[$p] = self::format($parsed, 'var(' . $var . ')');
        }
        return $out;
    }

    /** A colour value as plain CSS (calls JavaScript colour functions without an opacity). */
    public static function plain(string $color): string
    {
        return JsFn::isToken($color) ? JsFn::call($color, []) : $color;
    }

    public static function transparentTo(string $color): string
    {
        return self::withAlphaValue($color, '0') ?? 'rgb(255 255 255 / 0)';
    }

    /**
     * Flatten a nested palette: ['red' => [500 => '#f00', 'DEFAULT' => '#e00']] => ['red-500', 'red'].
     *
     * @return array<string,mixed>
     */
    public static function flatten(array $colors): array
    {
        $out = [];
        foreach ($colors as $k => $v) {
            if (is_array($v)) {
                foreach (self::flatten($v) as $kk => $vv) {
                    $out[$kk === 'DEFAULT' ? (string)$k : $k . '-' . $kk] = $vv;
                }
            } elseif ($v !== null) {
                // JavaScript's typeof null is 'object': Tailwind flattens it to nothing
                $out[(string)$k] = $v;
            }
        }
        return $out;
    }
}
