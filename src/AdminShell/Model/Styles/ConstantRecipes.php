<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\Styles;

use ReflectionClass;

/**
 * Reads how a class's string constants are written: which parts are literal text and which are other constants.
 *
 * `const BUTTON = self::BUTTON_BASE . ' ' . self::SECONDARY;` becomes
 * `[['ref', Class, 'BUTTON_BASE'], ' ', ['ref', Class, 'SECONDARY']]`, so the style catalog can rebuild BUTTON from
 * the effective (possibly overridden) BUTTON_BASE and SECONDARY. A constant written any other way (an array, a
 * function call, heredoc, interpolation) has no recipe: it is used as its value.
 */
class ConstantRecipes
{
    private const SKIP = [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT];

    /**
     * @param class-string $class
     * @return array<string, list<string|array{0: 'ref', 1: class-string, 2: string}>|null> Constant name => recipe.
     */
    public function read(string $class): array
    {
        $file = (new ReflectionClass($class))->getFileName();
        // phpcs:ignore Magento2.Functions.DiscouragedFunction -- Reads PHP source of a registered class, not user input.
        $source = $file && is_file($file) ? file_get_contents($file) : false;
        if (!is_string($source)) {
            return [];
        }

        $tokens = array_values(array_filter(
            // phpcs:ignore Magento2.Functions.DiscouragedFunction -- Inspect constant expressions without executing the source.
            token_get_all($source),
            static fn ($token) => !is_array($token) || !in_array($token[0], self::SKIP, true)
        ));
        [$namespace, $uses] = $this->imports($tokens);
        $short = substr($class, (int) strrpos('\\' . $class, '\\'));

        $recipes = [];
        $depth = 0;
        $inClass = false;
        $classDepth = 0;
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if ($token === '{' || (is_array($token) && in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;
                continue;
            }
            if ($token === '}') {
                $depth--;
                if ($inClass && $depth < $classDepth) {
                    $inClass = false;
                }
                continue;
            }
            if (!is_array($token)) {
                continue;
            }
            if (!$inClass && in_array($token[0], [T_CLASS, T_INTERFACE, T_TRAIT], true)
                && is_array($tokens[$i + 1] ?? null) && $tokens[$i + 1][1] === $short
            ) {
                $inClass = true;
                $classDepth = $depth + 1;
                continue;
            }
            if (!$inClass || $depth !== $classDepth || $token[0] !== T_CONST) {
                continue;
            }
            // const NAME = expr [, NAME = expr]* ;
            $i++;
            while ($i < $count) {
                if (is_array($tokens[$i]) && $tokens[$i][0] === T_STRING && ($tokens[$i + 1] ?? null) === '=') {
                    $name = $tokens[$i][1];
                    $i += 2;
                    $expression = [];
                    $nesting = 0;
                    while ($i < $count) {
                        $part = $tokens[$i];
                        if ($nesting === 0 && ($part === ',' || $part === ';')) {
                            break;
                        }
                        if (in_array($part, ['(', '['], true)) {
                            $nesting++;
                        } elseif (in_array($part, [')', ']'], true)) {
                            $nesting--;
                        }
                        $expression[] = $part;
                        $i++;
                    }
                    $recipes[$name] = $this->recipe($expression, $class, $namespace, $uses);
                }
                if (($tokens[$i] ?? ';') === ';') {
                    break;
                }
                $i++;
            }
        }

        return $recipes;
    }

    /**
     * @param list<string|array> $tokens
     * @return array{0: string, 1: array<string, string>}
     */
    private function imports(array $tokens): array
    {
        $namespace = '';
        $uses = [];
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if (!is_array($token)) {
                continue;
            }
            if ($token[0] === T_NAMESPACE && is_array($tokens[$i + 1] ?? null)) {
                $namespace = trim($tokens[$i + 1][1], '\\');
            } elseif ($token[0] === T_USE && is_array($tokens[$i + 1] ?? null)
                && in_array($tokens[$i + 1][0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)
            ) {
                $imported = trim($tokens[$i + 1][1], '\\');
                $alias = substr($imported, (int) strrpos('\\' . $imported, '\\'));
                if (is_array($tokens[$i + 2] ?? null) && $tokens[$i + 2][0] === T_AS && is_array($tokens[$i + 3] ?? null)) {
                    $alias = $tokens[$i + 3][1];
                }
                $uses[strtolower($alias)] = $imported;
            } elseif (in_array($token[0], [T_CLASS, T_INTERFACE, T_TRAIT], true)) {
                break;
            }
        }

        return [$namespace, $uses];
    }

    /**
     * @param list<string|array> $expression
     * @param array<string, string> $uses
     * @return list<string|array{0: 'ref', 1: class-string, 2: string}>|null
     */
    private function recipe(array $expression, string $class, string $namespace, array $uses): ?array
    {
        $parts = [];
        $expectOperand = true;
        $count = count($expression);
        for ($i = 0; $i < $count; $i++) {
            $token = $expression[$i];
            if (in_array($token, ['(', ')'], true)) {
                continue;
            }
            if ($token === '.') {
                if ($expectOperand) {
                    return null;
                }
                $expectOperand = true;
                continue;
            }
            if (!$expectOperand || !is_array($token)) {
                return null;
            }
            if ($token[0] === T_CONSTANT_ENCAPSED_STRING) {
                $literal = $this->literal($token[1]);
                if ($literal === null) {
                    return null;
                }
                $parts[] = $literal;
            } elseif (in_array($token[0], [T_STRING, T_STATIC, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)
                && is_array($expression[$i + 1] ?? null) && $expression[$i + 1][0] === T_DOUBLE_COLON
                && is_array($expression[$i + 2] ?? null) && $expression[$i + 2][0] === T_STRING
                && ($expression[$i + 3] ?? null) !== '('
            ) {
                $owner = $this->className($token[1], $class, $namespace, $uses);
                if ($owner === null) {
                    return null;
                }
                $parts[] = ['ref', $owner, $expression[$i + 2][1]];
                $i += 2;
            } else {
                return null;
            }
            $expectOperand = false;
        }

        return $parts && !$expectOperand ? $parts : null;
    }

    private function className(string $name, string $class, string $namespace, array $uses): ?string
    {
        $lower = strtolower($name);
        if ($lower === 'self' || $lower === 'static') {
            return $class;
        }
        if ($lower === 'parent') {
            return null;
        }
        if ($name[0] === '\\') {
            return ltrim($name, '\\');
        }
        $first = strtolower(strtok($name, '\\'));
        if (isset($uses[$first])) {
            return $uses[$first] . substr($name, strlen($first));
        }

        return ltrim($namespace . '\\' . $name, '\\');
    }

    /** A quoted literal without interpolation or escapes other than \\ and \' in single quotes. */
    private function literal(string $quoted): ?string
    {
        $quote = $quoted[0];
        $body = substr($quoted, 1, -1);
        if ($quote === "'") {
            return strtr($body, ['\\\\' => '\\', "\\'" => "'"]);
        }
        if ($quote === '"' && !str_contains($body, '\\') && !str_contains($body, '$')) {
            return $body;
        }

        return null;
    }
}
