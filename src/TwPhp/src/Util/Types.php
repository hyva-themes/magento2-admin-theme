<?php

declare(strict_types=1);

namespace Hyva\TwPhp\Util;

/**
 * Arbitrary-value type validators: a port of Tailwind v3.4's util/dataTypes.js (the `validate`
 * functions receive the *raw* inner value, e.g. `0_0_4px_red`, exactly like Tailwind).
 */
final class Types
{
    /** Types accepted in an explicit hint such as `[length:10px]`. */
    public const SUPPORTED = [
        'any', 'color', 'url', 'image', 'length', 'percentage', 'position', 'lookup', 'generic-name',
        'family-name', 'number', 'line-width', 'absolute-size', 'relative-size', 'shadow', 'size',
    ];

    private const LENGTH_UNITS = 'cm|mm|Q|in|pc|pt|px|em|ex|ch|rem|lh|rlh|vw|vh|vmin|vmax|vb|vi|svw|svh|lvw|lvh|dvw|dvh|cqw|cqh|cqi|cqb|cqmin|cqmax';

    /** Validate a raw arbitrary value against a type (`any` and `lookup` are handled by the caller). */
    public static function validate(string $type, string $v): bool
    {
        switch ($type) {
            case 'any':
                return true;
            case 'color':
                return self::color($v);
            case 'url':
                return strncmp($v, 'url(', strlen('url(')) === 0;
            case 'image':
                return self::image($v);
            case 'length':
                return self::length($v);
            case 'percentage':
                return self::percentage($v);
            case 'position':
                return self::position($v);
            case 'generic-name':
                return in_array($v, ['serif', 'sans-serif', 'monospace', 'cursive', 'fantasy', 'system-ui', 'ui-serif', 'ui-sans-serif', 'ui-monospace', 'ui-rounded', 'math', 'emoji', 'fangsong'], true);
            case 'family-name':
                return self::familyName($v);
            case 'number':
                return self::number($v);
            case 'line-width':
                return in_array($v, ['thin', 'medium', 'thick'], true);
            case 'absolute-size':
                return in_array($v, ['xx-small', 'x-small', 'small', 'medium', 'large', 'x-large', 'xx-large', 'xxx-large'], true);
            case 'relative-size':
                return in_array($v, ['larger', 'smaller'], true);
            case 'shadow':
                return self::shadow($v);
            case 'size':
                return self::backgroundSize($v);
            default:
                return false;
        }
    }

    public static function isCssFunction(string $v): bool
    {
        return (bool)preg_match('/^(?:min|max|clamp|calc)\(.*\)/', $v);
    }

    /** JavaScript's `!isNaN(Number(v))`. */
    public static function jsIsNumeric(string $v): bool
    {
        $t = trim($v);
        if ($t === '') {
            return true; // Number('') === 0
        }
        return (bool)preg_match('/^[+-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?$/', $t)
            || (bool)preg_match('/^0[xX][\da-fA-F]+$|^0[bB][01]+$|^0[oO][0-7]+$/', $t)
            || (bool)preg_match('/^[+-]?Infinity$/', $t);
    }

    public static function number(string $v): bool
    {
        return self::jsIsNumeric($v) || self::isCssFunction($v);
    }

    public static function percentage(string $v): bool
    {
        return (substr_compare($v, '%', -strlen('%')) === 0 && self::number((string) substr($v, 0, -1))) || self::isCssFunction($v);
    }

    public static function length(string $v): bool
    {
        // The `.?` is Tailwind's own (unescaped) pattern.
        return $v === '0'
            || (bool)preg_match('/^[+-]?[0-9]*.?[0-9]+(?:[eE][+-]?[0-9]+)?(?:' . self::LENGTH_UNITS . ')$/', $v)
            || self::isCssFunction($v);
    }

    public static function color(string $v): bool
    {
        return Color::isColor($v);
    }

    public static function image(string $v): bool
    {
        $images = 0;
        foreach (Str::splitTop($v, ',') as $part) {
            $part = Str::normalize($part);
            if (strncmp($part, 'var(', strlen('var(')) === 0) {
                continue;
            }
            if (strncmp($part, 'url(', strlen('url(')) === 0 || self::gradient($part)
                || preg_match('/^(?:element|image|cross-fade|image-set)\(/', $part)) {
                $images++;
                continue;
            }
            return false;
        }
        return $images > 0;
    }

    private static function gradient(string $v): bool
    {
        $v = Str::normalize($v);
        return (bool)preg_match('/^(?:conic|linear|radial|repeating-conic|repeating-linear|repeating-radial)-gradient\(/', $v);
    }

    public static function position(string $v): bool
    {
        $positions = 0;
        foreach (Str::splitTop($v, '_') as $part) {
            $part = Str::normalize($part);
            if (strncmp($part, 'var(', strlen('var(')) === 0) {
                continue;
            }
            if (in_array($part, ['center', 'top', 'right', 'bottom', 'left'], true) || self::length($part) || self::percentage($part)) {
                $positions++;
                continue;
            }
            return false;
        }
        return $positions > 0;
    }

    public static function familyName(string $v): bool
    {
        $fonts = 0;
        foreach (Str::splitTop($v, ',') as $part) {
            $part = Str::normalize($part);
            if (strncmp($part, 'var(', strlen('var(')) === 0) {
                continue;
            }
            if (strpos($part, ' ') !== false && !preg_match('/([\'"])([^"\']+)\1/', $part)) {
                return false;
            }
            if (preg_match('/^\d/', $part)) {
                return false;
            }
            $fonts++;
        }
        return $fonts > 0;
    }

    public static function backgroundSize(string $v): bool
    {
        foreach (Str::splitTop($v, ',') as $part) {
            $sizes = array_values(array_filter(Str::splitTop($part, '_'), static fn($s) => $s !== ''));
            if (count($sizes) === 1 && in_array($sizes[0], ['cover', 'contain'], true)) {
                continue;
            }
            if (count($sizes) !== 1 && count($sizes) !== 2) {
                return false;
            }
            foreach ($sizes as $size) {
                if (!(self::length($size) || self::percentage($size) || $size === 'auto')) {
                    return false;
                }
            }
        }
        return true;
    }

    public static function shadow(string $v): bool
    {
        foreach (self::parseBoxShadow(Str::normalize($v)) as $s) {
            if (!$s['valid']) {
                return false;
            }
        }
        return true;
    }

    /**
     * Port of parseBoxShadowValue.
     *
     * @return list<array{raw:string,valid:bool,keyword?:string,x?:string,y?:string,blur?:string,spread?:string,color?:string,unknown?:list<string>}>
     */
    public static function parseBoxShadow(string $input): array
    {
        $out = [];
        foreach (Str::splitTop($input, ',') as $shadow) {
            $value = trim($shadow);
            $r = ['raw' => $value];
            $seen = [];
            foreach (preg_split('/ +(?![^(]*\))/', $value) as $part) {
                if (!isset($seen['KEYWORD']) && in_array($part, ['inset', 'inherit', 'initial', 'revert', 'unset'], true)) {
                    $r['keyword'] = $part;
                    $seen['KEYWORD'] = true;
                } elseif (preg_match('/^-?(\d+|\.\d+)(.*?)$/', $part)) {
                    foreach (['X' => 'x', 'Y' => 'y', 'BLUR' => 'blur', 'SPREAD' => 'spread'] as $k => $field) {
                        if (!isset($seen[$k])) {
                            $r[$field] = $part;
                            $seen[$k] = true;
                            break;
                        }
                    }
                } elseif (!isset($r['color'])) {
                    $r['color'] = $part;
                } else {
                    $r['unknown'][] = $part;
                }
            }
            $r['valid'] = isset($r['x'], $r['y']);
            $out[] = $r;
        }
        return $out;
    }

    /** Port of formatBoxShadowValue (with every valid shadow's colour replaced by $color). */
    public static function formatBoxShadow(array $shadows): string
    {
        $out = [];
        foreach ($shadows as $s) {
            if (!$s['valid']) {
                $out[] = $s['raw'];
                continue;
            }
            $parts = array_filter(
                [$s['keyword'] ?? null, $s['x'] ?? null, $s['y'] ?? null, $s['blur'] ?? null, $s['spread'] ?? null, $s['color'] ?? null],
                static fn($p) => $p !== null && $p !== '',
            );
            $out[] = implode(' ', $parts);
        }
        return implode(', ', $out);
    }
}
