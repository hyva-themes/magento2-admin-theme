<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\V4\Ast\Node;
use Hyva\TwPhp\V4\Utils\Dimensions;
use Hyva\TwPhp\V4\Utils\Segment;

/** Port of css-functions.ts: `--alpha()`, `--spacing()`, `--theme()` and the legacy `theme()`. */
final class CssFunctions
{
    public const THEME_FUNCTION_INVOCATION = '/--alpha\(|--spacing\(|--theme\(|theme\(/';

    /** @param list<string> $rest */
    private static function alpha(DesignSystem $ds, Node $source, string $value, array $rest): string
    {
        $parts = array_map('trim', Segment::segment($value, '/'));
        $color = $parts[0] ?? '';
        $alpha = $parts[1] ?? '';

        if ($color === '' || $alpha === '') {
            throw new \Exception('The --alpha(…) function requires a color and an alpha value, e.g.: `--alpha(' . ($color !== '' ? $color : 'var(--my-color)') . ' / ' . ($alpha !== '' ? $alpha : '50%') . ')`');
        }
        if (count($rest) > 0) {
            throw new \Exception('The --alpha(…) function only accepts one argument, e.g.: `--alpha(' . ($color !== '' ? $color : 'var(--my-color)') . ' / ' . ($alpha !== '' ? $alpha : '50%') . ')`');
        }
        return UtilityHelpers::withAlpha($color, $alpha);
    }

    /** @param list<string> $rest */
    private static function spacing(DesignSystem $ds, Node $source, string $value, array $rest): string
    {
        if ($value === '') {
            throw new \Exception('The --spacing(…) function requires an argument, but received none.');
        }
        if (count($rest) > 0) {
            throw new \Exception('The --spacing(…) function only accepts a single argument, but received ' . (count($rest) + 1) . '.');
        }
        $multiplier = $ds->theme->resolve(null, ['--spacing']);
        if ($multiplier === null || $multiplier === '') {
            throw new \Exception('The --spacing(…) function requires that the `--spacing` theme variable exists, but it was not found.');
        }

        // Optimization:
        //
        // - We know that at this point the `--spacing` value must be set.
        // - We know that `--spacing` must be set to a `<length>` unit, such as `0.25rem`.
        // - We can assume that the `--spacing` value is not set to a `0`-like value. Otherwise `p-<anything>` would
        //   calculate as `0` which wouldn't make sense.
        //
        // - That means that a value of `0` can be replaced by `0px`. It's important to keep the unit so the value stays
        //   a `<length>`, e.g. when assigned to a custom property and later used inside `calc(…)`.
        // - That means that a value of `1` can be replaced by `multiplier`.
        $valueDimension = Dimensions::get($value);
        if ($valueDimension !== null) {
            if ($valueDimension[0] == 0.0) {
                return '0px';
            }
            if ($valueDimension[0] == 1.0) {
                return $multiplier;
            }
        }

        // No known optimizations available, use full calculation
        return 'calc(' . $multiplier . ' * ' . $value . ')';
    }

    /** @param list<string> $fallback */
    private static function theme(DesignSystem $ds, Node $source, string $path, array $fallback): string
    {
        if (strncmp($path, '--', 2) !== 0) {
            throw new \Exception('The --theme(…) function can only be used with CSS variables from your theme.');
        }

        $inline = false;

        // `--theme(… inline)` forces inline resolution
        if (substr($path, -7) === ' inline') {
            $inline = true;
            $path = substr($path, 0, -7);
        }

        // inside an at-rule (e.g. `@media (width >= --theme(…))`) the result is always inlined: CSS does not support
        // variables in these positions
        if ($source->kind() === 'at-rule') {
            $inline = true;
        }

        $resolvedValue = $ds->resolveThemeValue($path, $inline);

        if ($resolvedValue === null || $resolvedValue === '') {
            if (count($fallback) > 0) {
                return implode(', ', $fallback);
            }
            throw new \Exception('Could not resolve value for theme function: `theme(' . $path . ')`. Consider checking if the variable name is correct or provide a fallback value to silence this error.');
        }

        if (count($fallback) === 0) {
            return $resolvedValue;
        }

        $joinedFallback = implode(', ', $fallback);
        if ($joinedFallback === 'initial') {
            return $resolvedValue;
        }

        // when the resolved value is `initial`, resolve with the fallback value
        if ($resolvedValue === 'initial') {
            return $joinedFallback;
        }

        // inject the fallback of a `--theme(…)` into the fallback of a referenced `--theme(…)` or `var(…)`
        if (strncmp($resolvedValue, 'var(', 4) === 0 || strncmp($resolvedValue, 'theme(', 6) === 0 || strncmp($resolvedValue, '--theme(', 8) === 0) {
            $valueAst = ValueParser::parse($resolvedValue);
            self::injectFallbackForInitialFallback($valueAst, $joinedFallback);
            return ValueParser::toCss($valueAst);
        }

        return $resolvedValue;
    }

    /** @param list<string> $fallback */
    private static function legacyTheme(DesignSystem $ds, Node $source, string $path, array $fallback): string
    {
        $path = self::eventuallyUnquote($path);

        $resolvedValue = $ds->resolveThemeValue($path);

        if (($resolvedValue === null || $resolvedValue === '') && count($fallback) > 0) {
            return implode(', ', $fallback);
        }
        if ($resolvedValue === null || $resolvedValue === '') {
            throw new \Exception('Could not resolve value for theme function: `theme(' . $path . ')`. Consider checking if the path is correct or provide a fallback value to silence this error.');
        }
        return $resolvedValue;
    }

    /**
     * @param list<Node> $ast
     * @return int Features flags
     */
    public static function substituteFunctions(array $ast, DesignSystem $designSystem): int
    {
        $features = Features::NONE;
        Walk::walk($ast, static function ($node) use (&$features, $designSystem) {
            // find all declaration values
            if ($node->kind() === 'declaration' && $node->value !== null && $node->value !== '' && preg_match(self::THEME_FUNCTION_INVOCATION, $node->value)) {
                $features |= Features::THEME_FUNCTION;
                $node->value = self::substituteFunctionsInValue($node->value, $node, $designSystem);
                return null;
            }

            // find at-rules
            if ($node->kind() === 'at-rule') {
                if (
                    ($node->name === '@media' || $node->name === '@custom-media' || $node->name === '@container' || $node->name === '@supports')
                    && preg_match(self::THEME_FUNCTION_INVOCATION, $node->params)
                ) {
                    $features |= Features::THEME_FUNCTION;
                    $node->params = self::substituteFunctionsInValue($node->params, $node, $designSystem);
                }
            }
            return null;
        });
        return $features;
    }

    public static function substituteFunctionsInValue(string $value, Node $source, DesignSystem $designSystem): string
    {
        $ast = ValueParser::parse($value);
        Walk::walk($ast, static function (&$node) use ($source, $designSystem) {
            if ($node['kind'] === 'function' && in_array($node['value'], ['--alpha', '--spacing', '--theme', 'theme'], true)) {
                $args = array_map('trim', Segment::segment(trim(ValueParser::toCss($node['nodes'])), ','));
                $first = array_shift($args);
                $first = $first ?? '';
                switch ($node['value']) {
                    case '--alpha':
                        $result = self::alpha($designSystem, $source, $first, $args);
                        break;
                    case '--spacing':
                        $result = self::spacing($designSystem, $source, $first, $args);
                        break;
                    case '--theme':
                        $result = self::theme($designSystem, $source, $first, $args);
                        break;
                    default:
                        $result = self::legacyTheme($designSystem, $source, $first, $args);
                        break;
                }
                return WalkAction::replace(ValueParser::parse($result));
            }
            return null;
        });
        return ValueParser::toCss($ast);
    }

    private static function eventuallyUnquote(string $value): string
    {
        if ($value === '' || ($value[0] !== "'" && $value[0] !== '"')) {
            return $value;
        }
        $unquoted = '';
        $quoteChar = $value[0];
        $n = strlen($value);
        for ($i = 1; $i < $n - 1; $i++) {
            $currentChar = $value[$i];
            $nextChar = $value[$i + 1];
            if ($currentChar === '\\' && ($nextChar === $quoteChar || $nextChar === '\\')) {
                $unquoted .= $nextChar;
                $i++;
            } else {
                $unquoted .= $currentChar;
            }
        }
        return $unquoted;
    }

    /** @param list<array<string,mixed>> $ast */
    private static function injectFallbackForInitialFallback(array &$ast, string $fallback): void
    {
        Walk::walk($ast, static function (&$node) use ($fallback) {
            if ($node['kind'] !== 'function') {
                return null;
            }
            if ($node['value'] !== 'var' && $node['value'] !== 'theme' && $node['value'] !== '--theme') {
                return null;
            }
            if (count($node['nodes']) === 1) {
                $node['nodes'][] = ['kind' => 'word', 'value' => ', ' . $fallback];
            } else {
                $last = count($node['nodes']) - 1;
                if ($node['nodes'][$last]['kind'] === 'word' && $node['nodes'][$last]['value'] === 'initial') {
                    $node['nodes'][$last]['value'] = $fallback;
                }
            }
            return null;
        });
    }
}
