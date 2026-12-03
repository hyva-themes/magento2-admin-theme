<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Utils;

/** Port of `utils/infer-data-type.ts`. */
final class InferDataType
{
    private const HAS_NUMBER = '[+-]?\d*\.?\d+(?:[eE][+-]?\d+)?';

    private const LENGTH_UNITS = 'cm|mm|Q|in|pc|pt|px|em|ex|ch|rem|lh|rlh|vw|vh|vmin|vmax|vb|vi|svw|svh|lvw|lvh|dvw|dvh|cqw|cqh|cqi|cqb|cqmin|cqmax';

    /**
     * Determines the type of `$value` using syntax rules from CSS specs.
     *
     * @param list<string> $types one or more of color, length, percentage, ratio, number, integer, url, position,
     *                            bg-size, line-width, image, family-name, generic-name, absolute-size, relative-size,
     *                            angle, vector
     */
    public static function inferDataType(string $value, array $types): ?string
    {
        if (strncmp($value, 'var(', 4) === 0) {
            return null;
        }

        foreach ($types as $type) {
            if (self::check($type, $value)) {
                return $type;
            }
        }

        return null;
    }

    private static function check(string $type, string $value): bool
    {
        switch ($type) {
            case 'color':
                return IsColor::isColor($value);
            case 'length':
                return self::isLength($value);
            case 'percentage':
                return self::isPercentage($value);
            case 'ratio':
                return self::isFraction($value);
            case 'number':
                return self::isNumber($value);
            case 'integer':
                return self::isPositiveInteger($value);
            case 'url':
                return self::isUrl($value);
            case 'position':
                return self::isBackgroundPosition($value);
            case 'bg-size':
                return self::isBackgroundSize($value);
            case 'line-width':
                return self::isLineWidth($value);
            case 'image':
                return self::isImage($value);
            case 'family-name':
                return self::isFamilyName($value);
            case 'generic-name':
                return self::isGenericName($value);
            case 'absolute-size':
                return self::isAbsoluteSize($value);
            case 'relative-size':
                return self::isRelativeSize($value);
            case 'angle':
                return self::isAngle($value);
            case 'vector':
                return self::isVector($value);
        }
        return false;
    }

    private static function isUrl(string $value): bool
    {
        // /^url\(.*\)$/ (`.` does not match line terminators)
        return preg_match('/^url\(.*\)$/D', $value) === 1 && strpbrk($value, "\r\n") === false;
    }

    private static function isLineWidth(string $value): bool
    {
        foreach (Segment::segment($value, ' ') as $v) {
            if (!(self::isLength($v) || self::isNumber($v) || $v === 'thin' || $v === 'medium' || $v === 'thick')) {
                return false;
            }
        }
        return true;
    }

    private static function isImage(string $value): bool
    {
        $count = 0;

        foreach (Segment::segment($value, ',') as $part) {
            if (strncmp($part, 'var(', 4) === 0) {
                continue;
            }
            if (self::isUrl($part)) {
                $count += 1;
                continue;
            }
            if (preg_match('/^(repeating-)?(conic|linear|radial)-gradient\(/', $part) === 1) {
                $count += 1;
                continue;
            }
            if (preg_match('/^(?:element|image|cross-fade|image-set)\(/', $part) === 1) {
                $count += 1;
                continue;
            }
            return false;
        }

        return $count > 0;
    }

    private static function isGenericName(string $value): bool
    {
        switch ($value) {
            case 'serif':
            case 'sans-serif':
            case 'monospace':
            case 'cursive':
            case 'fantasy':
            case 'system-ui':
            case 'ui-serif':
            case 'ui-sans-serif':
            case 'ui-monospace':
            case 'ui-rounded':
            case 'math':
            case 'emoji':
            case 'fangsong':
                return true;
        }
        return false;
    }

    private static function isFamilyName(string $value): bool
    {
        $count = 0;

        foreach (Segment::segment($value, ',') as $part) {
            // If it starts with a digit, then it's not a family name
            if ($part !== '' && $part[0] >= '0' && $part[0] <= '9') {
                return false;
            }
            if (strncmp($part, 'var(', 4) === 0) {
                continue;
            }
            $count += 1;
        }

        return $count > 0;
    }

    private static function isAbsoluteSize(string $value): bool
    {
        switch ($value) {
            case 'xx-small':
            case 'x-small':
            case 'small':
            case 'medium':
            case 'large':
            case 'x-large':
            case 'xx-large':
            case 'xxx-large':
                return true;
        }
        return false;
    }

    private static function isRelativeSize(string $value): bool
    {
        return $value === 'larger' || $value === 'smaller';
    }

    private static function isNumber(string $value): bool
    {
        return preg_match('/^' . self::HAS_NUMBER . '$/D', $value) === 1 || MathOperators::hasMathFn($value);
    }

    private static function isPercentage(string $value): bool
    {
        return preg_match('/^' . self::HAS_NUMBER . '%$/D', $value) === 1 || MathOperators::hasMathFn($value);
    }

    private static function isFraction(string $value): bool
    {
        return preg_match('/^' . self::HAS_NUMBER . '\s*\/\s*' . self::HAS_NUMBER . '$/D', $value) === 1 || MathOperators::hasMathFn($value);
    }

    public static function isLength(string $value): bool
    {
        return preg_match('/^' . self::HAS_NUMBER . '(' . self::LENGTH_UNITS . ')$/D', $value) === 1
            || preg_match('/^(--spacing)\(/i', $value) === 1
            || MathOperators::hasMathFn($value);
    }

    private static function isBackgroundPosition(string $value): bool
    {
        $count = 0;

        foreach (Segment::segment($value, ' ') as $part) {
            if ($part === 'center' || $part === 'top' || $part === 'right' || $part === 'bottom' || $part === 'left') {
                $count += 1;
                continue;
            }
            if (strncmp($part, 'var(', 4) === 0) {
                continue;
            }
            if (self::isLength($part) || self::isPercentage($part)) {
                $count += 1;
                continue;
            }
            return false;
        }

        return $count > 0;
    }

    private static function isBackgroundSize(string $value): bool
    {
        $count = 0;

        foreach (Segment::segment($value, ',') as $size) {
            if ($size === 'cover' || $size === 'contain') {
                $count += 1;
                continue;
            }

            $values = Segment::segment($size, ' ');

            // Sizes must have exactly one or two values
            if (count($values) !== 1 && count($values) !== 2) {
                return false;
            }

            $every = true;
            foreach ($values as $v) {
                if (!($v === 'auto' || self::isLength($v) || self::isPercentage($v))) {
                    $every = false;
                    break;
                }
            }
            if ($every) {
                $count += 1;
                continue;
            }
        }

        return $count > 0;
    }

    private static function isAngle(string $value): bool
    {
        return preg_match('/^' . self::HAS_NUMBER . '(deg|rad|grad|turn)$/D', $value) === 1;
    }

    private static function isVector(string $value): bool
    {
        return preg_match('/^' . self::HAS_NUMBER . ' +' . self::HAS_NUMBER . ' +' . self::HAS_NUMBER . '$/D', $value) === 1;
    }

    /**
     * `String(Number(value)) === String(value)` for a numeric string/number: returns the number or null.
     *
     * @param string|int|float $value
     */
    private static function canonicalNumber($value): ?float
    {
        if (is_string($value)) {
            if (preg_match('/^-?\d+(?:\.\d+)?(?:e[+-]\d+)?$/D', $value) !== 1) {
                return null;
            }
            $num = (float) $value;
            return JsNumber::toString($num) === $value ? $num : null;
        }
        // `String(null)`, `String(true)`: never equal to the number's string
        return is_int($value) || is_float($value) ? (float) $value : null;
    }

    /**
     * Returns true if the value can be parsed as a positive whole number.
     *
     * @param string|int|float $value
     */
    public static function isPositiveInteger($value): bool
    {
        $num = self::canonicalNumber($value);
        return $num !== null && is_finite($num) && floor($num) === $num && $num >= 0;
    }

    /** @param string|int|float $value */
    public static function isStrictPositiveInteger($value): bool
    {
        $num = self::canonicalNumber($value);
        return $num !== null && is_finite($num) && floor($num) === $num && $num > 0;
    }

    /** @param string|int|float $value */
    public static function isValidSpacingMultiplier($value): bool
    {
        return self::isMultipleOf($value, 0.25);
    }

    /** @param string|int|float $value */
    public static function isValidOpacityValue($value): bool
    {
        return self::isMultipleOf($value, 0.25);
    }

    /**
     * Ensures a number (or numeric string) is a multiple of another number and has no unnecessary leading or
     * trailing zeros.
     *
     * @param string|int|float $value
     */
    private static function isMultipleOf($value, float $divisor): bool
    {
        $num = self::canonicalNumber($value);
        return $num !== null && is_finite($num) && $num >= 0 && fmod($num, $divisor) === 0.0;
    }
}
