<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Utils;

/** Port of `utils/math-operators.ts`. */
final class MathOperators
{
    private const MATH_FUNCTIONS = [
        'calc', 'min', 'max', 'clamp', 'mod', 'rem', 'sin', 'cos', 'tan', 'asin', 'acos', 'atan', 'atan2', 'pow',
        'sqrt', 'hypot', 'log', 'exp', 'round',
    ];

    public static function hasMathFn(string $input): bool
    {
        if (strpos($input, '(') === false) {
            return false;
        }
        foreach (self::MATH_FUNCTIONS as $fn) {
            if (strpos($input, $fn . '(') !== false) {
                return true;
            }
        }
        return false;
    }

    private static function code(string $s, int $i): int
    {
        return $i >= 0 && $i < strlen($s) ? ord($s[$i]) : -1;
    }

    public static function addWhitespaceAroundMathOperators(string $input): string
    {
        // Bail early if there are no math functions in the input
        $any = false;
        foreach (self::MATH_FUNCTIONS as $fn) {
            if (strpos($input, $fn) !== false) {
                $any = true;
                break;
            }
        }
        if (!$any) {
            return $input;
        }

        $result = '';
        /** @var list<bool> $formattable */
        $formattable = [];

        $valuePos = null;
        $lastValuePos = null;
        $len = strlen($input);

        for ($i = 0; $i < $len; $i++) {
            $char = ord($input[$i]);

            // Track a number followed by a unit: then this is not a function call.
            if ($char >= 0x30 && $char <= 0x39) {
                $valuePos = $i;
            } elseif (
                $valuePos !== null
                && ($char === 0x25 || ($char >= 0x61 && $char <= 0x7a) || ($char >= 0x41 && $char <= 0x5a))
            ) {
                $valuePos = $i;
            } else {
                $lastValuePos = $valuePos;
                $valuePos = null;
            }

            if ($char === 0x28) {
                $result .= $input[$i];

                // Scan backwards to determine the function name.
                $start = $i;
                for ($j = $i - 1; $j >= 0; $j--) {
                    $inner = ord($input[$j]);
                    if ($inner >= 0x30 && $inner <= 0x39) {
                        $start = $j;
                    } elseif ($inner >= 0x61 && $inner <= 0x7a) {
                        $start = $j;
                    } else {
                        break;
                    }
                }

                $fn = substr($input, $start, $i - $start);

                if (in_array($fn, self::MATH_FUNCTIONS, true)) {
                    array_unshift($formattable, true);
                    continue;
                } elseif (($formattable[0] ?? false) && $fn === '') {
                    // nested parens inside a math function
                    array_unshift($formattable, true);
                    continue;
                }

                array_unshift($formattable, false);
                continue;
            } elseif ($char === 0x29) {
                $result .= $input[$i];
                array_shift($formattable);
            } elseif ($char === 0x2c && ($formattable[0] ?? false)) {
                $result .= ', ';
                continue;
            } elseif ($char === 0x20 && ($formattable[0] ?? false) && self::code($result, strlen($result) - 1) === 0x20) {
                continue;
            } elseif (($char === 0x2b || $char === 0x2a || $char === 0x2f || $char === 0x2d) && ($formattable[0] ?? false)) {
                $trimmed = JsString::trimEnd($result);
                $tl = strlen($trimmed);
                $prev = self::code($trimmed, $tl - 1);
                $prevPrev = self::code($trimmed, $tl - 2);
                $next = self::code($input, $i + 1);

                // Scientific notation, e.g.: `-3.4e-2`
                if (($prev === 0x65 || $prev === 0x45) && $prevPrev >= 0x30 && $prevPrev <= 0x39) {
                    $result .= $input[$i];
                    continue;
                } elseif ($prev === 0x2b || $prev === 0x2a || $prev === 0x2f || $prev === 0x2d) {
                    // preceded by an operator
                    $result .= $input[$i];
                    continue;
                } elseif ($prev === 0x28 || $prev === 0x2c) {
                    // beginning of an argument
                    $result .= $input[$i];
                    continue;
                } elseif (self::code($input, $i - 1) === 0x20) {
                    // spaces before the operator: add them only after it
                    $result .= $input[$i] . ' ';
                } elseif (
                    ($prev >= 0x30 && $prev <= 0x39)
                    || ($next >= 0x30 && $next <= 0x39)
                    || $prev === 0x29
                    || $next === 0x28
                    || $next === 0x2b || $next === 0x2a || $next === 0x2f || $next === 0x2d
                    || ($lastValuePos !== null && $lastValuePos === $i - 1)
                ) {
                    $result .= ' ' . $input[$i] . ' ';
                } else {
                    $result .= $input[$i];
                }
            } else {
                $result .= $input[$i];
            }
        }

        return $result;
    }
}
