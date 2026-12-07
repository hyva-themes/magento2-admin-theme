<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\V4\Ast\AtRule;
use Hyva\TwPhp\V4\Ast\Declaration;
use Hyva\TwPhp\V4\Utils\Escape;
use Hyva\TwPhp\V4\Utils\InferDataType;
use Hyva\TwPhp\V4\Utils\JsNumber;
use Hyva\TwPhp\V4\Utils\JsString;
use Hyva\TwPhp\V4\Utils\Segment;

/**
 * Port of the tail of utilities.ts (`BARE_VALUE_DATA_TYPES`, `createCssUtility`, `resolveValueFunction`): the engine
 * behind the `@utility` directive.
 *
 * ValueParser nodes are plain arrays (see {@see ValueParser}); `Walk::walk` works on objects only, so value ASTs are
 * traversed with the private `walkValue` below (same semantics as `walk.ts`, enter hook only).
 */
final class CssUtility
{
    // Only allowed bare value data types, to prevent creating new syntax that we typically don't support right now.
    // E.g.: `--value(color)` would allow you to use `text-#0088cc` as a valid utility, which is not what we want.
    public const BARE_VALUE_DATA_TYPES = [
        'number', // 2.5
        'integer', // 8
        'ratio', // 2/3
        'percentage', // 25%
    ];

    private const DEFAULT_SPACING_SUGGESTIONS = [
        '0', '0.5', '1', '1.5', '2', '2.5', '3', '3.5', '4', '5', '6', '7', '8', '9', '10', '11', '12', '14', '16', '20',
        '24', '28', '32', '36', '40', '44', '48', '52', '56', '60', '64', '72', '80', '96',
    ];

    /**
     * Receiver of `console.warn(...)` output (one string per call). Defaults to STDERR; tests may replace it.
     *
     * @var callable|null
     */
    public static $warn = null;

    public static function warn(string $message): void
    {
        if (self::$warn !== null) {
            (self::$warn)($message);
            return;
        }
        if (defined('STDERR')) {
            fwrite(STDERR, $message . "\n");
        }
    }

    /**
     * @return (callable(DesignSystem):void)|null a function that registers the utility on a design system, or null when
     *                                            the name is neither a valid static nor functional utility name
     */
    public static function createCssUtility(AtRule $node): ?callable
    {
        // Allow escaped characters in the name for compatibility with formatters and other parsers, to ensure valid CSS
        // syntax. E.g.: `@utility foo-1\/2`.
        //
        // Note: the actual utility will be `foo-1/2`
        $name = Escape::unescape($node->params);

        // Functional utilities. E.g.: `tab-size-*`
        if (self::isValidFunctionalUtilityName($name)) {
            return static function (DesignSystem $designSystem) use ($node, $name): void {
                self::registerFunctional($node, $name, $designSystem);
            };
        }

        if (self::isValidStaticUtilityName($name)) {
            return static function (DesignSystem $designSystem) use ($node, $name): void {
                $designSystem->utilities->static($name, static function () use ($node): array {
                    return array_map([AstUtil::class, 'cloneAstNode'], $node->nodes);
                });
            };
        }

        return null;
    }

    private static function registerFunctional(AtRule $node, string $name, DesignSystem $designSystem): void
    {
        $storage = [
            '--value' => ['usedSpacingInteger' => false, 'usedSpacingNumber' => false, 'themeKeys' => [], 'literals' => []],
            '--modifier' => ['usedSpacingInteger' => false, 'usedSpacingNumber' => false, 'themeKeys' => [], 'literals' => []],
        ];

        // Pre-process the AST to make it easier to work with.
        //
        // - Normalize theme values used in `--value(…)` and `--modifier(…)` functions.
        // - Track information for suggestions
        Walk::walk($node->nodes, static function ($child) use (&$storage) {
            if (!($child instanceof Declaration)) {
                return null;
            }
            if ($child->value === null || $child->value === '') {
                return null;
            }
            if (strpos($child->value, '--value(') === false && strpos($child->value, '--modifier(') === false) {
                return null;
            }

            $declarationValueAst = ValueParser::parse($child->value);

            // Required manipulations:
            //
            // - `--value(--spacing)`                 -> `--value(--spacing-*)`
            // - `--value(--spacing- *)`              -> `--value(--spacing-*)`
            // - `--value(--text- * --line-height)`   -> `--value(--text-*--line-height)`
            // - `--value(--text --line-height)`      -> `--value(--text-*--line-height)`
            // - `--value(--text-\\* --line-height)`  -> `--value(--text-*--line-height)`
            // - `--value([ *])`                      -> `--value([*])`
            //
            // Once Prettier / Biome handle these better (e.g.: not crashing without `\\*` or not inserting
            // whitespace) then most of these can go away.
            self::walkValue($declarationValueAst, static function (array &$fn) use (&$storage) {
                if ($fn['kind'] !== 'function') {
                    return null;
                }

                // Track usage of `--spacing(…)`
                if (
                    $fn['value'] === '--spacing'
                    // Quick bail check if we already know that `--value` and `--modifier` are using the full
                    // `--spacing` theme scale.
                    && !($storage['--modifier']['usedSpacingNumber'] && $storage['--value']['usedSpacingNumber'])
                ) {
                    self::walkValue($fn['nodes'], static function (array &$n) use (&$storage) {
                        if ($n['kind'] !== 'function') {
                            return null;
                        }
                        if ($n['value'] !== '--value' && $n['value'] !== '--modifier') {
                            return null;
                        }
                        $key = $n['value'];

                        foreach ($n['nodes'] as $arg) {
                            if ($arg['kind'] !== 'word') {
                                continue;
                            }

                            if ($arg['value'] === 'integer') {
                                $storage[$key]['usedSpacingInteger'] = true;
                            } elseif ($arg['value'] === 'number') {
                                $storage[$key]['usedSpacingNumber'] = true;

                                // Once both `--value` and `--modifier` are using the full `number` spacing scale,
                                // then there's no need to continue
                                if ($storage['--modifier']['usedSpacingNumber'] && $storage['--value']['usedSpacingNumber']) {
                                    return WalkAction::stop();
                                }
                            }
                        }
                        return null;
                    });
                    return WalkAction::continue();
                }

                if ($fn['value'] !== '--value' && $fn['value'] !== '--modifier') {
                    return null;
                }

                $args = Segment::segment(ValueParser::toCss($fn['nodes']), ',');
                foreach ($args as $idx => $arg) {
                    // Transform escaped `\\*` -> `*`
                    $arg = str_replace('\\*', '*', $arg);

                    // Ensure `--value(--foo --bar)` becomes `--value(--foo-*--bar)`
                    $arg = (string) preg_replace('/--(.*?)\s--(.*?)/', '--$1-*--$2', $arg);

                    // Remove whitespace, e.g.: `--value([ *])` -> `--value([*])`
                    $arg = (string) preg_replace('/\s+/', '', $arg);

                    // Ensure multiple `-*` becomes a single `-*`
                    $arg = (string) preg_replace('/(-\*){2,}/', '-*', $arg);

                    // Ensure trailing `-*` exists if `-*` isn't present yet
                    if (strlen($arg) >= 2 && $arg[0] === '-' && $arg[1] === '-' && strpos($arg, '(') === false && strpos($arg, '-*') === false) {
                        $arg .= '-*';
                    }

                    $args[$idx] = $arg;
                }
                $fn['nodes'] = ValueParser::parse(implode(',', $args));

                foreach ($fn['nodes'] as $n) {
                    $v = $n['kind'] === 'word' ? $n['value'] : '';
                    $first = $v !== '' ? $v[0] : '';
                    $last = $v !== '' ? $v[strlen($v) - 1] : '';

                    // Track literal values
                    if ($n['kind'] === 'word' && ($first === '"' || $first === "'") && $first === $last) {
                        $storage[$fn['value']]['literals'][(string) substr($v, 1, -1)] = true;
                    }

                    // Track theme keys
                    elseif ($n['kind'] === 'word' && strlen($v) >= 2 && $first === '-' && $v[1] === '-') {
                        // `replace(/-\*.*$/g, '')`
                        $pos = strpos($v, '-*');
                        $storage[$fn['value']]['themeKeys'][$pos === false ? $v : substr($v, 0, $pos)] = true;
                    }

                    // Validate bare value data types
                    elseif (
                        $n['kind'] === 'word'
                        && !($first === '[' && $last === ']') // Ignore arbitrary values
                        && !in_array($v, self::BARE_VALUE_DATA_TYPES, true)
                    ) {
                        self::warn(
                            'Unsupported bare value data type: "' . $v . "\".\nOnly valid data types are: "
                            . implode(', ', array_map(static function (string $x): string {
                                return '"' . $x . '"';
                            }, self::BARE_VALUE_DATA_TYPES)) . ".\n"
                        );
                        // TODO (upstream): Once we properly track the location of the node, we can clean this up in
                        //       a better way.
                        $dataType = $v;
                        $copy = $fn; // `structuredClone`: arrays are copied by value
                        $sentinelValue = '¶';
                        self::walkValue($copy['nodes'], static function (array &$cn) use ($dataType, $sentinelValue) {
                            if ($cn['kind'] === 'word' && $cn['value'] === $dataType) {
                                return WalkAction::replaceSkip([ValueParser::word($sentinelValue)]);
                            }
                            return null;
                        });
                        $underline = str_repeat('^', self::jsLength(ValueParser::toCss([$n])));
                        $copyCss = ValueParser::toCss([$copy]);
                        $pos = strpos($copyCss, $sentinelValue);
                        $offset = $pos === false ? -1 : self::jsLength(substr($copyCss, 0, $pos));
                        $output = implode("\n", [
                            '```css',
                            ValueParser::toCss([$fn]),
                            str_repeat(' ', max(0, $offset)) . $underline,
                            '```',
                        ]);
                        self::warn($output);
                    }
                }
                return null;
            });

            $child->value = ValueParser::toCss($declarationValueAst);
            return null;
        });

        $designSystem->utilities->functional(substr($name, 0, -2), static function (Candidate $candidate) use ($node, $designSystem) {
            /** @var AtRule $atRule */
            $atRule = AstUtil::cloneAstNode($node);

            $value = $candidate->value;
            $modifier = $candidate->modifier;

            // Functional CSS utilities must resolve at least one `--value(…)`. Use `--default(…)` inside `--value(…)`
            // for the omitted-value case.

            // Whether `--value(…)` was used
            $usedValueFn = false;

            // Whether any of the declarations successfully resolved a `--value(…)`. E.g:
            // ```css
            // @utility tab-size-* {
            //   tab-size: --value(integer);
            //   tab-size: --value(--tab-size);
            //   tab-size: --value([integer]);
            // }
            // ```
            // Any of these `tab-size` declarations have to resolve to a valid in order to make the utility valid.
            $resolvedValueFn = false;

            // Whether `--modifier(…)` was used
            $usedModifierFn = false;

            // Whether any of the declarations successfully resolved a `--modifier(…)`
            $resolvedModifierFn = false;

            // A map of all declarations we replaced and their parent rules (spl_object_id => [declaration, parent]).
            // We might need to remove some later on. E.g.: remove declarations that used `--value(number)` when
            // `--value(ratio)` was resolved.
            $resolvedDeclarations = [];

            // Whether `--value(ratio)` was resolved
            $resolvedRatioValue = false;

            $root = [$atRule];
            Walk::walk($root, static function ($n, VisitContext $ctx) use (
                $value, $modifier, $designSystem, &$usedValueFn, &$resolvedValueFn, &$usedModifierFn,
                &$resolvedModifierFn, &$resolvedDeclarations, &$resolvedRatioValue
            ) {
                $parent = $ctx->parent;
                if ($parent === null || (!($parent instanceof \Hyva\TwPhp\V4\Ast\StyleRule) && !($parent instanceof AtRule))) {
                    return null;
                }
                if (!($n instanceof Declaration)) {
                    return null;
                }
                if ($n->value === null || $n->value === '') {
                    return null;
                }

                $shouldRemoveDeclaration = false;

                $valueAst = ValueParser::parse($n->value);
                self::walkValue($valueAst, static function (array &$valueNode) use (
                    $n, $parent, $value, $modifier, $designSystem, &$usedValueFn, &$resolvedValueFn, &$usedModifierFn,
                    &$resolvedModifierFn, &$resolvedDeclarations, &$resolvedRatioValue, &$shouldRemoveDeclaration
                ) {
                    if ($valueNode['kind'] !== 'function') {
                        return null;
                    }

                    // Value function, e.g.: `--value(integer)`
                    if ($valueNode['value'] === '--value') {
                        $usedValueFn = true;

                        $resolved = self::resolveValueFunction($value, $valueNode, $designSystem);
                        if ($resolved !== null) {
                            $resolvedValueFn = true;
                            if (!empty($resolved['ratio'])) {
                                $resolvedRatioValue = true;
                            } else {
                                $resolvedDeclarations[spl_object_id($n)] = [$n, $parent];
                            }
                            return WalkAction::replaceSkip($resolved['nodes']);
                        }

                        // Drop the declaration in case we couldn't resolve the value
                        // (`usedValueFn ||= false` is a no-op)
                        $shouldRemoveDeclaration = true;
                        return WalkAction::stop();
                    }

                    // Modifier function, e.g.: `--modifier(integer)`
                    elseif ($valueNode['value'] === '--modifier') {
                        $usedModifierFn = true;

                        $replacement = self::resolveValueFunction($modifier, $valueNode, $designSystem);
                        if ($replacement !== null) {
                            $resolvedModifierFn = true;
                            return WalkAction::replaceSkip($replacement['nodes']);
                        }

                        // Drop the declaration in case we couldn't resolve the value
                        $shouldRemoveDeclaration = true;
                        return WalkAction::stop();
                    }
                    return null;
                });

                if ($shouldRemoveDeclaration) {
                    return WalkAction::replaceSkip([]);
                }

                $n->value = ValueParser::toCss($valueAst);
                return null;
            });

            // Functional CSS utilities require `--value(…)`, and one of those branches must resolve for the candidate to be
            // valid.
            if (!$usedValueFn || !$resolvedValueFn) {
                return false;
            }

            // Used `--modifier(…)` but nothing resolved
            if ($usedModifierFn && !$resolvedModifierFn && $modifier !== null) {
                return false;
            }

            // Resolved `--value(ratio)` and `--modifier(…)`, which is invalid
            if ($resolvedRatioValue && $resolvedModifierFn) {
                return false;
            }

            // When a candidate has a modifier, then the `--modifier(…)` must resolve correctly or the
            // `--value(ratio)` must resolve correctly.
            if ($modifier !== null && !$resolvedRatioValue && !$resolvedModifierFn) {
                return false;
            }

            // Resolved `--value(ratio)`, so all other declarations that didn't use `--value(ratio)` should be
            // removed. E.g.: `--value(number)` would otherwise resolve for `foo-1/2`.
            if ($resolvedRatioValue) {
                foreach ($resolvedDeclarations as $entry) {
                    $declaration = $entry[0];
                    $parent = $entry[1];
                    $idx = array_search($declaration, $parent->nodes, true);
                    if ($idx !== false) {
                        array_splice($parent->nodes, $idx, 1);
                    }
                }
            }

            return $atRule->nodes;
        });

        $designSystem->utilities->suggest(substr($name, 0, -2), static function () use (&$storage, $designSystem): array {
            $values = [];
            $modifiers = [];

            foreach ([[&$values, '--value'], [&$modifiers, '--modifier']] as $pair) {
                $target = &$pair[0];
                $s = $storage[$pair[1]];

                // Suggest literal values. E.g.: `--value('literal')`
                foreach ($s['literals'] as $literal => $_) {
                    $target[] = (string) $literal;
                }

                // Suggest `--spacing(…)` values. E.g.: `--spacing(--value(integer))`
                if ($s['usedSpacingNumber']) {
                    foreach (self::DEFAULT_SPACING_SUGGESTIONS as $v) {
                        $target[] = $v;
                    }
                } elseif ($s['usedSpacingInteger']) {
                    foreach (self::DEFAULT_SPACING_SUGGESTIONS as $v) {
                        if (InferDataType::isPositiveInteger($v)) {
                            $target[] = $v;
                        }
                    }
                }

                // Suggest theme values. E.g.: `--value(--color-*)`
                foreach ($designSystem->theme->keysInNamespaces(array_map('strval', array_keys($s['themeKeys']))) as $v) {
                    $target[] = (string) preg_replace('/(\d+)_(\d+)/', '$1.$2', $v);
                }
                unset($target);
            }

            return [['values' => $values, 'modifiers' => $modifiers]];
        });
    }

    /**
     * @param UtilityValue|CandidateModifier|null $value
     * @param array<string,mixed> $fn a ValueParser function node
     * @return array{nodes:list<array<string,mixed>>,ratio?:bool}|null
     */
    private static function resolveValueFunction($value, array $fn, DesignSystem $designSystem): ?array
    {
        // No value provided, we can try `--default(…)`
        if ($value === null) {
            foreach ($fn['nodes'] as $arg) {
                // Resolve default value, e.g.: `--default(…)`
                if ($arg['kind'] === 'function' && $arg['value'] === '--default') {
                    return ['nodes' => $arg['nodes']];
                }
            }

            return null;
        }

        foreach ($fn['nodes'] as $arg) {
            $isWord = $arg['kind'] === 'word';
            $av = $isWord ? $arg['value'] : '';
            $first = $av !== '' ? $av[0] : '';
            $last = $av !== '' ? $av[strlen($av) - 1] : '';

            // Resolve literal value, e.g.: `--modifier('closest-side')`
            if (
                $value->kind === 'named'
                && $isWord
                // Should be wrapped in quotes
                && ($first === "'" || $first === '"')
                && $last === $first
                // Values should match
                && (string) substr($av, 1, -1) === $value->value
            ) {
                return ['nodes' => ValueParser::parse($value->value)];
            }

            // Resolving theme value, e.g.: `--value(--color)`
            elseif ($value->kind === 'named' && $isWord && strlen($av) >= 2 && $first === '-' && $av[1] === '-') {
                $themeKey = $av;

                // Resolve the theme value, e.g.: `--value(--color)`
                if (substr($themeKey, -2) === '-*') {
                    // Without `-*` postfix
                    $themeKey = (string) substr($themeKey, 0, -2);

                    $resolved = $designSystem->theme->resolve($value->value, [$themeKey]);
                    if ($resolved !== null && $resolved !== '') {
                        return ['nodes' => ValueParser::parse($resolved)];
                    }
                }

                // Split `--text-*--line-height` into `--text` and `--line-height`
                else {
                    $nestedKeys = explode('-*', $themeKey);
                    if (count($nestedKeys) <= 1) {
                        continue;
                    }

                    // Resolve theme values with nested keys, e.g.: `--value(--text-*--line-height)`
                    $themeKeys = [array_shift($nestedKeys)];
                    $resolved = $designSystem->theme->resolveWith($value->value, $themeKeys, $nestedKeys);
                    if ($resolved !== null) {
                        $options = $resolved[1];

                        // Resolve the value from the `options`
                        $r = $options[array_pop($nestedKeys)] ?? null;
                        if ($r !== null && $r !== '') {
                            return ['nodes' => ValueParser::parse($r)];
                        }
                    }
                }
            }

            // Bare value, e.g.: `--value(integer)`
            elseif ($value->kind === 'named' && $isWord) {
                // Limit the bare value types, to prevent new syntax that we don't want to support. E.g.: `text-#000`
                // is something we don't want to support, but could be built this way.
                if (!in_array($av, self::BARE_VALUE_DATA_TYPES, true)) {
                    continue;
                }

                // `'fraction' in value`: only named candidate values carry a fraction
                $resolved = $av === 'ratio' && $value instanceof UtilityValue ? $value->fraction : $value->value;
                if ($resolved === null || $resolved === '') {
                    continue;
                }

                $type = InferDataType::inferDataType($resolved, [$av]);
                if ($type === null) {
                    continue;
                }

                // Ratio must be a valid fraction, e.g.: <integer>/<integer>
                if ($type === 'ratio') {
                    // `segment(resolved, '/').map(Number)`: a missing side is NaN
                    $parts = Segment::segment($resolved, '/');
                    $lhs = isset($parts[0]) ? JsNumber::parse($parts[0]) : null;
                    $rhs = isset($parts[1]) ? JsNumber::parse($parts[1]) : null;
                    if ($lhs === null || $rhs === null || !InferDataType::isPositiveInteger($lhs) || !InferDataType::isPositiveInteger($rhs)) {
                        continue;
                    }
                }

                // Non-integer numbers should be a valid multiplier, e.g.: `1.5`
                elseif ($type === 'number' && !InferDataType::isValidSpacingMultiplier($resolved)) {
                    continue;
                }

                // Percentages must be an integer, e.g.: `50%`
                elseif ($type === 'percentage' && !InferDataType::isPositiveInteger((string) substr($resolved, 0, -1))) {
                    continue;
                }

                if ($type === 'ratio') {
                    $parts = Segment::segment($resolved, '/');

                    return ['nodes' => ValueParser::parse(JsString::trim($parts[0]) . ' / ' . JsString::trim($parts[1] ?? '')), 'ratio' => true];
                }

                return ['nodes' => ValueParser::parse($resolved), 'ratio' => false];
            }

            // Arbitrary value, e.g.: `--value([integer])`
            elseif ($value->kind === 'arbitrary' && $isWord && $first === '[' && $last === ']') {
                $dataType = (string) substr($av, 1, -1);

                // Allow any data type, e.g.: `--value([*])`
                if ($dataType === '*') {
                    return ['nodes' => ValueParser::parse($value->value)];
                }

                // The forced arbitrary value hint must match the expected data type.
                //
                // ```css
                // @utility tab-* {
                //   tab-size: --value([integer]);
                // }
                // ```
                //
                // Given a candidate like `tab-(color:var(--my-value))`, should not match because `color` and
                // `integer` don't match.
                $hint = $value instanceof UtilityValue ? $value->dataType : null;
                if ($hint !== null && $hint !== '' && $hint !== $dataType) {
                    continue;
                }

                // Use the provided data type hint
                if ($hint !== null && $hint !== '') {
                    return ['nodes' => ValueParser::parse($value->value)];
                }

                // No data type hint provided, so we have to infer it
                $type = InferDataType::inferDataType($value->value, [$dataType]);
                if ($type !== null) {
                    return ['nodes' => ValueParser::parse($value->value)];
                }
            }
        }

        return null;
    }

    /** JavaScript `string.length` (UTF-16 code units). */
    private static function jsLength(string $s): int
    {
        $n = strlen($s);
        if (preg_match('/[\x80-\xff]/', $s) !== 1) {
            return $n;
        }
        $len = 0;
        for ($i = 0; $i < $n; $i++) {
            $c = ord($s[$i]);
            if ($c < 0x80) {
                $len++;
            } elseif ($c >= 0xf0) {
                $len += 2;
            } elseif ($c >= 0xc0) {
                $len++;
            }
        }
        return $len;
    }

    /**
     * `walk()` for ValueParser (array) nodes: depth-first, enter hook only. The hook receives the node by reference and
     * returns null or a {@see WalkAction}.
     *
     * @param list<array<string,mixed>> $ast
     * @param callable $enter
     * @return bool true when the walk was stopped
     */
    private static function walkValue(array &$ast, callable $enter): bool
    {
        $i = 0;
        while ($i < count($ast)) {
            $node = &$ast[$i];
            $result = $enter($node);
            $kind = $result === null ? WalkAction::CONTINUE : $result->kind;

            switch ($kind) {
                case WalkAction::CONTINUE:
                    if (isset($node['nodes']) && $node['nodes'] !== []) {
                        if (self::walkValue($node['nodes'], $enter)) {
                            return true;
                        }
                    }
                    unset($node);
                    $i++;
                    break;
                case WalkAction::SKIP:
                    unset($node);
                    $i++;
                    break;
                case WalkAction::STOP:
                    return true;
                case WalkAction::REPLACE:
                    unset($node);
                    array_splice($ast, $i, 1, $result->nodes);
                    break;
                case WalkAction::REPLACE_STOP:
                    unset($node);
                    array_splice($ast, $i, 1, $result->nodes);
                    return true;
                case WalkAction::REPLACE_SKIP:
                    unset($node);
                    array_splice($ast, $i, 1, $result->nodes);
                    $i += count($result->nodes);
                    break;
                default:
                    throw new \InvalidArgumentException('Invalid `WalkAction`.');
            }
        }
        return false;
    }

    /** `isValidStaticUtilityName`: aligned with the Oxide scanner rules. */
    public static function isValidStaticUtilityName(string $name): bool
    {
        if (preg_match('/^-?[a-z][a-zA-Z0-9_-]*/', $name, $m) !== 1) {
            return false; // Invalid root
        }

        $root = $m[0];
        $value = (string) substr($name, strlen($root));

        // Root should not end in `-` if there is no value: `tab-size-`
        if ($value === '' && substr($root, -1) === '-') {
            return false;
        }

        // No remaining value is valid: `tab-size`
        if ($value === '') {
            return true;
        }

        // Any valid (static) utility should be valid including:
        // - Bare values with `.`: `p-1.5`
        // - Bare values with `%`: `w-50%`
        // - With an embedded modifier: `text-xs/8`
        $seenSlash = false;
        $length = strlen($value);
        for ($i = 0; $i < $length; $i++) {
            $char = ord($value[$i]);
            switch ($char) {
                case 37: // `%`
                    // A percentage is only valid at the end of the value
                    if ($i !== $length - 1) {
                        return false;
                    }

                    // A percent is only valid when preceded by a digit. E.g.: `w-%` is invalid
                    $previous = $i > 0 ? $value[$i - 1] : $root[strlen($root) - 1];
                    if ($previous < '0' || $previous > '9') {
                        return false;
                    }
                    break;

                case 47: // `/`
                    // A slash must be followed by at least 1 character. E.g.: `foo/` is invalid
                    if ($i === $length - 1) {
                        return false;
                    }

                    // A slash can only appear once. E.g.: `foo/bar/baz` is invalid
                    if ($seenSlash) {
                        return false;
                    }
                    $seenSlash = true;
                    break;

                case 46: // `.`
                    // Dots are only allowed between digits. E.g.: `p-1.a` is invalid
                    $previous = $i > 0 ? $value[$i - 1] : $root[strlen($root) - 1];
                    if ($previous < '0' || $previous > '9') {
                        return false;
                    }

                    $next = $i + 1 < $length ? $value[$i + 1] : '';
                    // (a missing next character is `NaN` in the TS: the comparisons are false and it is accepted)
                    if ($next !== '' && ($next < '0' || $next > '9')) {
                        return false;
                    }
                    break;

                // Allowed special characters
                case 95: // `_`
                case 45: // `-`
                    break;

                default:
                    if (($char >= 97 && $char <= 122) || ($char >= 65 && $char <= 90) || ($char >= 48 && $char <= 57)) {
                        break;
                    }

                    // Everything else is invalid
                    return false;
            }
        }

        return true;
    }

    /** `isValidFunctionalUtilityName` */
    public static function isValidFunctionalUtilityName(string $name): bool
    {
        if (substr($name, -2) !== '-*') {
            return false; // Missing '-*' suffix
        }
        $name = (string) substr($name, 0, -2);

        if (preg_match('/^-?[a-z][a-zA-Z0-9_-]*/', $name, $m) !== 1) {
            return false; // Invalid root
        }

        $root = $m[0];
        $value = (string) substr($name, strlen($root));

        // No remaining value is valid: `tab-size-*`.
        //
        // Backwards compatibility: a root ending in `-` was valid and correctly scanned by Oxide. This means that custom
        // utilities can result in candidates such as `foo--bar`.
        return $value === '';
    }
}
