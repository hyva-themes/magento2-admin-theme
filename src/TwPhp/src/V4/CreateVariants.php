<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use SplObjectStorage;
use Hyva\TwPhp\V4\Ast\AtRoot;
use Hyva\TwPhp\V4\Ast\AtRule;
use Hyva\TwPhp\V4\Ast\Node;
use Hyva\TwPhp\V4\Ast\StyleRule;
use Hyva\TwPhp\V4\Utils\CompareBreakpoints;
use Hyva\TwPhp\V4\Utils\InferDataType;
use Hyva\TwPhp\V4\Utils\JsString;
use Hyva\TwPhp\V4\Utils\Segment;

/**
 * Port of `createVariants`, `quoteAttributeValue`, `substituteAtSlot` and `substituteAtVariant` of variants.ts.
 *
 * NOTE (deviation from the TS, needed because PHP objects cannot change class): the `not` variant replaces its rule
 * node with `Object.assign(ruleNode, otherNode)` in TS, which can turn an at-rule into a style rule. Its apply function
 * therefore returns the node that now stands for the rule (a `Node`; the same object when the class did not change).
 * The caller (`Compile::applyVariant`) must replace `$child` by the returned node when it differs from `$child`.
 */
final class CreateVariants
{
    /** @var list<string> */
    private static $conditionalRules = ['@media', '@supports', '@container'];

    public static function createVariants(Theme $theme): Variants
    {
        // In the future we may want to support returning a rule here if some complex variant requires it. For now
        // pure mutation is sufficient and will be the most performant.
        $variants = new Variants();

        /** Register a static variant like `hover`. */
        $staticVariant = static function (string $name, array $selectors, array $options = []) use ($variants): void {
            $compounds = $options['compounds'] ?? Variants::compoundsForSelectors($selectors);

            $variants->static(
                $name,
                static function ($r) use ($selectors) {
                    $nodes = [];
                    foreach ($selectors as $selector) {
                        $nodes[] = AstUtil::rule($selector, $r->nodes);
                    }
                    $r->nodes = $nodes;
                },
                ['compounds' => $compounds]
            );
        };

        $staticVariant('*', [':is(& > *)'], ['compounds' => Compounds::NEVER]);
        $staticVariant('**', [':is(& *)'], ['compounds' => Compounds::NEVER]);

        $keysOf = static function (array $map): array {
            $keys = [];
            foreach ($map as $key => $_) {
                $key = (string) $key;
                if ($key !== Theme::NULL_KEY) {
                    $keys[] = $key;
                }
            }
            return $keys;
        };

        $compoundSuggest = static function (string $name) use ($variants): void {
            $variants->suggest($name, static function () use ($variants, $name): array {
                $out = [];
                foreach ($variants->keys() as $key) {
                    if ($variants->compoundsWith($name, $key)) {
                        $out[] = $key;
                    }
                }
                return $out;
            });
        };

        $variants->compound('not', Compounds::STYLE_RULES | Compounds::AT_RULES, static function ($ruleNode, $variant) {
            if ($variant->variant->kind === 'arbitrary' && $variant->variant->relative) {
                return false;
            }

            if ($variant->modifier !== null) {
                return false;
            }

            $didApply = false;
            $newNode = null; // the replacement computed inside the walk (applied afterwards)

            $list = [$ruleNode];
            Walk::walk($list, static function ($node, $ctx) use (&$didApply, &$newNode) {
                if ($node->kind() !== 'rule' && $node->kind() !== 'at-rule') {
                    return WalkAction::continue();
                }
                if (count($node->nodes) > 0) {
                    return WalkAction::continue();
                }

                // Throw out any candidates with variants using nested style rules
                $atRules = [];
                $styleRules = [];

                $path = $ctx->path();
                $path[] = $node;

                foreach ($path as $p) {
                    if ($p->kind() === 'at-rule') {
                        $atRules[] = $p;
                    } elseif ($p->kind() === 'rule') {
                        $styleRules[] = $p;
                    }
                }

                if (count($atRules) > 1) {
                    return WalkAction::stop();
                }
                if (count($styleRules) > 1) {
                    return WalkAction::stop();
                }

                $rules = [];

                foreach ($styleRules as $sr) {
                    $selector = self::negateSelector($sr->selector);
                    if ($selector === null || $selector === '') {
                        $didApply = false;
                        return WalkAction::stop();
                    }

                    $rules[] = AstUtil::styleRule($selector, []);
                }

                foreach ($atRules as $ar) {
                    $negatedAtRule = self::negateAtRule($ar);
                    if ($negatedAtRule === null) {
                        $didApply = false;
                        return WalkAction::stop();
                    }

                    $rules[] = $negatedAtRule;
                }

                $newNode = AstUtil::styleRule('&', $rules);

                // Track that the variant was actually applied
                $didApply = true;

                return WalkAction::skip();
            });

            $result = $ruleNode;
            if ($newNode !== null) {
                $result = self::assignNode($ruleNode, $newNode);
            }

            // TODO: Tweak group, peer, has to ignore intermediate `&` selectors (maybe?)
            if ($result instanceof StyleRule && $result->selector === '&' && count($result->nodes) === 1) {
                $result = self::assignNode($result, $result->nodes[0]);
            }

            // If the node wasn't modified, this variant is not compatible with `not-*` so discard the candidate.
            if (!$didApply) {
                return false;
            }

            return $result;
        });

        $compoundSuggest('not');

        $variants->compound('group', Compounds::STYLE_RULES, self::groupLike($theme, 'group', '&:is(%s *)'));
        $compoundSuggest('group');

        $variants->compound('peer', Compounds::STYLE_RULES, self::groupLike($theme, 'peer', '&:is(%s ~ *)'));
        $compoundSuggest('peer');

        $staticVariant('first-letter', ['&::first-letter']);
        $staticVariant('first-line', ['&::first-line']);

        $staticVariant('marker', [
            '& *::marker',
            '&::marker',
            '& *::-webkit-details-marker',
            '&::-webkit-details-marker',
        ]);

        $staticVariant('selection', ['& *::selection', '&::selection']);
        $staticVariant('file', ['&::file-selector-button']);
        $staticVariant('placeholder', ['&::placeholder']);
        $staticVariant('backdrop', ['&::backdrop']);
        $staticVariant('details-content', ['&::details-content']);

        {
            $contentProperties = static function (): AtRoot {
                return AstUtil::atRoot([
                    AstUtil::atRule('@property', '--tw-content', [
                        AstUtil::decl('syntax', '"*"'),
                        AstUtil::decl('initial-value', '""'),
                        AstUtil::decl('inherits', 'false'),
                    ]),
                ]);
            };
            $variants->static(
                'before',
                static function ($v) use ($contentProperties) {
                    $v->nodes = [
                        AstUtil::styleRule('&::before', array_merge([
                            $contentProperties(),
                            AstUtil::decl('content', 'var(--tw-content)'),
                        ], $v->nodes)),
                    ];
                },
                ['compounds' => Compounds::NEVER]
            );

            $variants->static(
                'after',
                static function ($v) use ($contentProperties) {
                    $v->nodes = [
                        AstUtil::styleRule('&::after', array_merge([
                            $contentProperties(),
                            AstUtil::decl('content', 'var(--tw-content)'),
                        ], $v->nodes)),
                    ];
                },
                ['compounds' => Compounds::NEVER]
            );
        }

        // Positional
        $staticVariant('first', ['&:first-child']);
        $staticVariant('last', ['&:last-child']);
        $staticVariant('only', ['&:only-child']);
        $staticVariant('odd', ['&:nth-child(odd)']);
        $staticVariant('even', ['&:nth-child(even)']);
        $staticVariant('first-of-type', ['&:first-of-type']);
        $staticVariant('last-of-type', ['&:last-of-type']);
        $staticVariant('only-of-type', ['&:only-of-type']);

        // State
        $staticVariant('visited', ['&:visited']);
        $staticVariant('target', ['&:target']);
        $staticVariant('open', ['&:is([open], :popover-open, :open)']);

        // Forms
        $staticVariant('default', ['&:default']);
        $staticVariant('checked', ['&:checked']);
        $staticVariant('indeterminate', ['&:indeterminate']);
        $staticVariant('placeholder-shown', ['&:placeholder-shown']);
        $staticVariant('autofill', ['&:autofill']);
        $staticVariant('optional', ['&:optional']);
        $staticVariant('required', ['&:required']);
        $staticVariant('valid', ['&:valid']);
        $staticVariant('invalid', ['&:invalid']);
        $staticVariant('user-valid', ['&:user-valid']);
        $staticVariant('user-invalid', ['&:user-invalid']);
        $staticVariant('in-range', ['&:in-range']);
        $staticVariant('out-of-range', ['&:out-of-range']);
        $staticVariant('read-only', ['&:read-only']);

        // Content
        $staticVariant('empty', ['&:empty']);

        // Interactive
        $staticVariant('focus-within', ['&:focus-within']);
        $variants->static('hover', static function ($r) {
            $r->nodes = [AstUtil::styleRule('&:hover', [AstUtil::atRule('@media', '(hover: hover)', $r->nodes)])];
        });
        $staticVariant('focus', ['&:focus']);
        $staticVariant('focus-visible', ['&:focus-visible']);
        $staticVariant('active', ['&:active']);
        $staticVariant('enabled', ['&:enabled']);
        $staticVariant('disabled', ['&:disabled']);

        $staticVariant('inert', ['&:is([inert], [inert] *)']);

        $variants->compound('in', Compounds::STYLE_RULES, static function ($ruleNode, $variant) {
            if ($variant->modifier !== null) {
                return false;
            }

            $didApply = false;

            $list = [$ruleNode];
            Walk::walk($list, static function ($node, $ctx) use (&$didApply) {
                if ($node->kind() !== 'rule') {
                    return WalkAction::continue();
                }

                // Throw out any candidates with variants using nested style rules
                foreach ($ctx->path() as $parent) {
                    if ($parent->kind() !== 'rule') {
                        continue;
                    }

                    $didApply = false;
                    return WalkAction::stop();
                }

                // Replace `&` in target variant with `*`, so variants like `&:hover` become `:where(*:hover) &`.
                // The `*` will often be optimized away.
                $node->selector = ':where(' . str_replace('&', '*', $node->selector) . ') &';

                // Track that the variant was actually applied
                $didApply = true;
                return null;
            });

            // If the node wasn't modified, this variant is not compatible with `in-*` so discard the candidate.
            if (!$didApply) {
                return false;
            }
            return null;
        });

        $compoundSuggest('in');

        $variants->compound('has', Compounds::STYLE_RULES, static function ($ruleNode, $variant) {
            if ($variant->modifier !== null) {
                return false;
            }

            $didApply = false;

            $list = [$ruleNode];
            Walk::walk($list, static function ($node, $ctx) use (&$didApply) {
                if ($node->kind() !== 'rule') {
                    return WalkAction::continue();
                }

                // Throw out any candidates with variants using nested style rules
                foreach ($ctx->path() as $parent) {
                    if ($parent->kind() !== 'rule') {
                        continue;
                    }

                    $didApply = false;
                    return WalkAction::stop();
                }

                // Replace `&` in target variant with `*`, so variants like `&:hover` become `&:has(*:hover)`.
                // The `*` will often be optimized away.
                $node->selector = '&:has(' . str_replace('&', '*', $node->selector) . ')';

                // Track that the variant was actually applied
                $didApply = true;
                return null;
            });

            // If the node wasn't modified, this variant is not compatible with `has-*` so discard the candidate.
            if (!$didApply) {
                return false;
            }
            return null;
        });

        $compoundSuggest('has');

        $variants->functional('aria', static function ($ruleNode, $variant) {
            if ($variant->value === null || $variant->modifier !== null) {
                return false;
            }

            if ($variant->value->kind === 'arbitrary') {
                $selector = '[aria-' . self::quoteAttributeValue($variant->value->value) . ']';
                if (AttributeSelectorParser::parse($selector) === null) {
                    return false;
                }
                $ruleNode->nodes = [AstUtil::styleRule('&' . $selector, $ruleNode->nodes)];
            } else {
                $selector = '[aria-' . $variant->value->value . '="true"]';
                if (AttributeSelectorParser::parse($selector) === null) {
                    return false;
                }
                $ruleNode->nodes = [AstUtil::styleRule('&' . $selector, $ruleNode->nodes)];
            }
            return null;
        });

        $variants->suggest('aria', static function (): array {
            return [
                'busy',
                'checked',
                'disabled',
                'expanded',
                'hidden',
                'pressed',
                'readonly',
                'required',
                'selected',
            ];
        });

        $variants->functional('data', static function ($ruleNode, $variant) {
            if ($variant->value === null || $variant->modifier !== null) {
                return false;
            }

            $selector = '[data-' . self::quoteAttributeValue($variant->value->value) . ']';
            if (AttributeSelectorParser::parse($selector) === null) {
                return false;
            }

            $ruleNode->nodes = [AstUtil::styleRule('&' . $selector, $ruleNode->nodes)];
            return null;
        });

        foreach (['nth' => 'nth-child', 'nth-last' => 'nth-last-child', 'nth-of-type' => 'nth-of-type', 'nth-last-of-type' => 'nth-last-of-type'] as $name => $pseudo) {
            $variants->functional($name, static function ($ruleNode, $variant) use ($pseudo) {
                if ($variant->value === null || $variant->modifier !== null) {
                    return false;
                }

                // Only numeric bare values are allowed
                if ($variant->value->kind === 'named' && !InferDataType::isPositiveInteger($variant->value->value)) {
                    return false;
                }

                $ruleNode->nodes = [AstUtil::styleRule('&:' . $pseudo . '(' . $variant->value->value . ')', $ruleNode->nodes)];
                return null;
            });
        }

        $variants->functional(
            'supports',
            static function ($ruleNode, $variant) {
                if ($variant->value === null || $variant->modifier !== null) {
                    return false;
                }

                $value = $variant->value->value;

                // When the value starts with `not()`, `selector()`, `font-tech()`, or other functions, we can use the
                // value as-is.
                if (preg_match('/^[\w-]*\s*\(/', $value) === 1) {
                    // Chrome has a bug where `(condition1)or(condition2)` is not valid, but
                    // `(condition1) or (condition2)` is supported.
                    $query = (string) preg_replace('/\b(and|or|not)\b/', ' $1 ', $value);

                    $ruleNode->nodes = [AstUtil::atRule('@supports', $query, $ruleNode->nodes)];
                    return null;
                }

                // When `supports-[display]` is used as a shorthand, we need to make sure that this becomes a valid
                // CSS supports condition.
                //
                // E.g.: `supports-[display]` -> `@supports (display: var(--tw))`
                if (strpos($value, ':') === false) {
                    $value = $value . ': var(--tw)';
                }

                // When `supports-[display:flex]` is used, we need to make sure that this becomes a valid CSS supports
                // condition by wrapping it in parens. We also have to make sure that we wrap the value in parens if
                // the last character is a paren already for situations where we are testing against a CSS custom
                // property.
                if ($value === '' || $value[0] !== '(' || substr($value, -1) !== ')') {
                    $value = '(' . $value . ')';
                }

                $ruleNode->nodes = [AstUtil::atRule('@supports', $value, $ruleNode->nodes)];
                return null;
            },
            ['compounds' => Compounds::AT_RULES]
        );

        $staticVariant('motion-safe', ['@media (prefers-reduced-motion: no-preference)']);
        $staticVariant('motion-reduce', ['@media (prefers-reduced-motion: reduce)']);

        $staticVariant('contrast-more', ['@media (prefers-contrast: more)']);
        $staticVariant('contrast-less', ['@media (prefers-contrast: less)']);

        {
            // Helper to compare variants by their resolved values, this is used by the responsive variants (`sm`,
            // `md`, ...), `min-*`, `max-*` and container queries (`@`).
            $compareBreakpointVariants = static function (Variant $a, Variant $z, string $direction, $lookup): int {
                if ($a === $z) {
                    return 0;
                }
                $aValue = $lookup($a);
                if ($aValue === null) {
                    return $direction === 'asc' ? -1 : 1;
                }

                $zValue = $lookup($z);
                if ($zValue === null) {
                    return $direction === 'asc' ? 1 : -1;
                }

                return CompareBreakpoints::compareBreakpoints($aValue, $zValue, $direction);
            };

            // A memoizing lookup keyed on the variant object (DefaultMap in TS)
            $defaultMap = static function (callable $init): callable {
                $cache = new SplObjectStorage();
                return static function (Variant $variant) use ($cache, $init): ?string {
                    if (!isset($cache[$variant])) {
                        $cache[$variant] = [$init($variant)];
                    }
                    return $cache[$variant][0];
                };
            };

            // Breakpoints
            {
                $breakpoints = $theme->namespace('--breakpoint');
                $resolvedBreakpoints = $defaultMap(static function (Variant $variant) use ($theme): ?string {
                    switch ($variant->kind) {
                        case 'static':
                            return $theme->resolveValue((string) $variant->root, ['--breakpoint']);

                        case 'functional':
                            if ($variant->value === null || $variant->modifier !== null) {
                                return null;
                            }

                            $value = null;

                            if ($variant->value->kind === 'arbitrary') {
                                $value = $variant->value->value;
                            } elseif ($variant->value->kind === 'named') {
                                $value = $theme->resolveValue($variant->value->value, ['--breakpoint']);
                            }

                            if ($value === null || $value === '') {
                                return null;
                            }
                            if (strpos($value, 'var(') !== false) {
                                return null;
                            }

                            return $value;

                        default:
                            return null;
                    }
                });

                // Max
                $variants->group(
                    static function () use ($variants, $resolvedBreakpoints): void {
                        $variants->functional(
                            'max',
                            static function ($ruleNode, $variant) use ($resolvedBreakpoints) {
                                if ($variant->modifier !== null) {
                                    return false;
                                }
                                $value = $resolvedBreakpoints($variant);
                                if ($value === null) {
                                    return false;
                                }

                                $ruleNode->nodes = [AstUtil::atRule('@media', '(width < ' . $value . ')', $ruleNode->nodes)];
                                return null;
                            },
                            ['compounds' => Compounds::AT_RULES]
                        );
                    },
                    static function ($a, $z) use ($compareBreakpointVariants, $resolvedBreakpoints): int {
                        return $compareBreakpointVariants($a, $z, 'desc', $resolvedBreakpoints);
                    }
                );

                $variants->suggest('max', static function () use ($breakpoints, $keysOf): array {
                    return $keysOf($breakpoints);
                });

                // Min
                $variants->group(
                    static function () use ($variants, $theme, $resolvedBreakpoints): void {
                        // Registers breakpoint variants like `sm`, `md`, `lg`, etc.
                        foreach ($theme->namespace('--breakpoint') as $key => $value) {
                            $key = (string) $key;
                            if ($key === Theme::NULL_KEY) {
                                continue;
                            }
                            $variants->static(
                                $key,
                                static function ($ruleNode) use ($value) {
                                    $ruleNode->nodes = [AstUtil::atRule('@media', '(width >= ' . $value . ')', $ruleNode->nodes)];
                                },
                                ['compounds' => Compounds::AT_RULES]
                            );
                        }

                        $variants->functional(
                            'min',
                            static function ($ruleNode, $variant) use ($resolvedBreakpoints) {
                                if ($variant->modifier !== null) {
                                    return false;
                                }
                                $value = $resolvedBreakpoints($variant);
                                if ($value === null) {
                                    return false;
                                }

                                $ruleNode->nodes = [AstUtil::atRule('@media', '(width >= ' . $value . ')', $ruleNode->nodes)];
                                return null;
                            },
                            ['compounds' => Compounds::AT_RULES]
                        );
                    },
                    static function ($a, $z) use ($compareBreakpointVariants, $resolvedBreakpoints): int {
                        return $compareBreakpointVariants($a, $z, 'asc', $resolvedBreakpoints);
                    }
                );

                $variants->suggest('min', static function () use ($breakpoints, $keysOf): array {
                    return $keysOf($breakpoints);
                });
            }

            {
                $widths = $theme->namespace('--container');

                // Container queries
                $resolvedWidths = $defaultMap(static function (Variant $variant) use ($theme): ?string {
                    if ($variant->kind !== 'functional') {
                        return null;
                    }
                    if ($variant->value === null) {
                        return null;
                    }

                    $value = null;

                    if ($variant->value->kind === 'arbitrary') {
                        $value = $variant->value->value;
                    } elseif ($variant->value->kind === 'named') {
                        $value = $theme->resolveValue($variant->value->value, ['--container']);
                    }

                    if ($value === null || $value === '') {
                        return null;
                    }
                    if (strpos($value, 'var(') !== false) {
                        return null;
                    }

                    return $value;
                });

                $containerQuery = static function (string $op) use ($resolvedWidths): callable {
                    return static function ($ruleNode, $variant) use ($resolvedWidths, $op) {
                        $value = $resolvedWidths($variant);
                        if ($value === null) {
                            return false;
                        }

                        $ruleNode->nodes = [
                            AstUtil::atRule(
                                '@container',
                                $variant->modifier !== null
                                    ? $variant->modifier->value . ' (width ' . $op . ' ' . $value . ')'
                                    : '(width ' . $op . ' ' . $value . ')',
                                $ruleNode->nodes
                            ),
                        ];
                        return null;
                    };
                };

                $variants->group(
                    static function () use ($variants, $containerQuery): void {
                        $variants->functional('@max', $containerQuery('<'), ['compounds' => Compounds::AT_RULES]);
                    },
                    static function ($a, $z) use ($compareBreakpointVariants, $resolvedWidths): int {
                        return $compareBreakpointVariants($a, $z, 'desc', $resolvedWidths);
                    }
                );

                $variants->suggest('@max', static function () use ($widths, $keysOf): array {
                    return $keysOf($widths);
                });

                $variants->group(
                    static function () use ($variants, $containerQuery): void {
                        $variants->functional('@', $containerQuery('>='), ['compounds' => Compounds::AT_RULES]);
                        $variants->functional('@min', $containerQuery('>='), ['compounds' => Compounds::AT_RULES]);
                    },
                    static function ($a, $z) use ($compareBreakpointVariants, $resolvedWidths): int {
                        return $compareBreakpointVariants($a, $z, 'asc', $resolvedWidths);
                    }
                );

                $variants->suggest('@min', static function () use ($widths, $keysOf): array {
                    return $keysOf($widths);
                });

                $variants->suggest('@', static function () use ($widths, $keysOf): array {
                    return $keysOf($widths);
                });
            }
        }

        $staticVariant('portrait', ['@media (orientation: portrait)']);
        $staticVariant('landscape', ['@media (orientation: landscape)']);

        $staticVariant('ltr', ['&:where(:dir(ltr), [dir="ltr"], [dir="ltr"] *)']);
        $staticVariant('rtl', ['&:where(:dir(rtl), [dir="rtl"], [dir="rtl"] *)']);

        $staticVariant('dark', ['@media (prefers-color-scheme: dark)']);

        $staticVariant('starting', ['@starting-style']);

        $staticVariant('print', ['@media print']);

        $staticVariant('forced-colors', ['@media (forced-colors: active)']);

        $staticVariant('inverted-colors', ['@media (inverted-colors: inverted)']);

        $staticVariant('pointer-none', ['@media (pointer: none)']);
        $staticVariant('pointer-coarse', ['@media (pointer: coarse)']);
        $staticVariant('pointer-fine', ['@media (pointer: fine)']);
        $staticVariant('any-pointer-none', ['@media (any-pointer: none)']);
        $staticVariant('any-pointer-coarse', ['@media (any-pointer: coarse)']);
        $staticVariant('any-pointer-fine', ['@media (any-pointer: fine)']);

        $staticVariant('noscript', ['@media (scripting: none)']);

        return $variants;
    }

    /**
     * The shared body of the `group` and `peer` variants.
     *
     * @param string $format sprintf format of the final selector (`%s` = the possibly `:is()`-wrapped selector)
     */
    private static function groupLike(Theme $theme, string $name, string $format): callable
    {
        return static function ($ruleNode, $variant) use ($theme, $name, $format) {
            if ($variant->variant->kind === 'arbitrary' && $variant->variant->relative) {
                return false;
            }

            $prefix = $theme->prefix !== null && $theme->prefix !== '' ? $theme->prefix . '\\:' : '';

            // Name the group/peer by appending the modifier to the class itself if present.
            $variantSelector = $variant->modifier !== null
                ? ':where(.' . $prefix . $name . '\\/' . $variant->modifier->value . ')'
                : ':where(.' . $prefix . $name . ')';

            $didApply = false;

            $list = [$ruleNode];
            Walk::walk($list, static function ($node, $ctx) use (&$didApply, $variantSelector, $format) {
                if ($node->kind() !== 'rule') {
                    return WalkAction::continue();
                }

                // Throw out any candidates with variants using nested style rules
                foreach ($ctx->path() as $parent) {
                    if ($parent->kind() !== 'rule') {
                        continue;
                    }

                    $didApply = false;
                    return WalkAction::stop();
                }

                // For most variants we rely entirely on CSS nesting to build-up the final selector, but there is no
                // way to use CSS nesting to make `&` refer to just the `.group` class the way we'd need to for these
                // variants, so we need to replace it in the selector ourselves.
                $selector = str_replace('&', $variantSelector, $node->selector);

                // When the selector is a selector _list_ we need to wrap it in `:is` to make sure the matching
                // behavior is consistent with the original variant / selector.
                if (count(Segment::segment($selector, ',')) > 1) {
                    $selector = ':is(' . $selector . ')';
                }

                $node->selector = str_replace('%s', $selector, $format);

                // Track that the variant was actually applied
                $didApply = true;
                return null;
            });

            // If the node wasn't modified, this variant is not compatible with `group-*`/`peer-*` so discard it.
            if (!$didApply) {
                return false;
            }
            return null;
        };
    }

    /** @return AtRule|null */
    private static function negateAtRule(AtRule $rule): ?AtRule
    {
        foreach (self::$conditionalRules as $ruleName) {
            if ($ruleName !== $rule->name) {
                continue;
            }

            $conditions = Segment::segment($rule->params, ',');

            // We don't support things like `@media screen, print` because the negation would be
            // `@media not screen and print` and we don't want to deal with that complexity.
            if (count($conditions) > 1) {
                return null;
            }

            $conditions = self::negateConditions($rule->name, $conditions);
            return AstUtil::atRule($rule->name, implode(', ', $conditions));
        }

        return null;
    }

    /**
     * @param list<string> $conditions
     * @return list<string>
     */
    private static function negateConditions(string $ruleName, array $conditions): array
    {
        $out = [];
        foreach ($conditions as $condition) {
            switch ($ruleName) {
                case '@container':
                    $ast = ValueParser::parse(trim($condition, " \t\n\r\x0B\x0C"));
                    $n = count($ast);

                    // @container {query}
                    if ($n >= 1 && $ast[0]['kind'] === 'function') {
                        $out[] = 'not ' . $condition;
                    }

                    // @container not {query}
                    elseif ($n >= 3 && $ast[0]['kind'] === 'word' && $ast[0]['value'] === 'not' && $ast[2]['kind'] === 'function') {
                        // Drop the leading `not` and its separator
                        array_splice($ast, 0, 2);
                        $out[] = ValueParser::toCss($ast);
                    }

                    // @container {name} not {query}
                    elseif (
                        $n >= 5 && $ast[0]['kind'] === 'word' && $ast[2]['kind'] === 'word' && $ast[2]['value'] === 'not'
                        && $ast[4]['kind'] === 'function'
                    ) {
                        // Drop the `not` and its separator
                        array_splice($ast, 2, 2);
                        $out[] = ValueParser::toCss($ast);
                    }

                    // @container {name} {query}
                    elseif ($n >= 3 && $ast[0]['kind'] === 'word' && $ast[0]['value'] !== 'not' && $ast[2]['kind'] === 'function') {
                        // Inject a separator and a `not`, after the `name`
                        array_splice($ast, 1, 0, [ValueParser::separator(' '), ValueParser::word('not')]);
                        $out[] = ValueParser::toCss($ast);
                    }

                    // Fallback
                    else {
                        $out[] = 'not ' . $condition;
                    }
                    break;

                default:
                    $condition = trim($condition, " \t\n\r\x0B\x0C");

                    $parts = Segment::segment($condition, ' ');

                    // @media not {query}
                    // @supports not {query}
                    if ($parts[0] === 'not') {
                        $out[] = implode(' ', array_slice($parts, 1));
                        break;
                    }

                    $out[] = 'not ' . $condition;
            }
        }
        return $out;
    }

    private static function negateSelector(string $selector): ?string
    {
        if (strpos($selector, '::') !== false) {
            return null;
        }

        $selectors = [];
        foreach (Segment::segment($selector, ',') as $sel) {
            // Replace `&` in target variant with `*`, so variants like `&:hover` become `&:not(*:hover)`. The `*`
            // will often be optimized away.
            $selectors[] = str_replace('&', '*', $sel);
        }

        return '&:not(' . implode(', ', $selectors) . ')';
    }

    /**
     * `Object.assign(target, source)` for nodes: mutates `$target` when both have the same class, otherwise returns
     * `$source` (carrying over the source locations of `$target`) as the node that replaces `$target`.
     */
    private static function assignNode(Node $target, Node $source): Node
    {
        if ($target instanceof StyleRule && $source instanceof StyleRule) {
            $target->selector = $source->selector;
            $target->nodes = $source->nodes;
            if ($source->src !== null) {
                $target->src = $source->src;
            }
            if ($source->dst !== null) {
                $target->dst = $source->dst;
            }
            return $target;
        }
        if ($target instanceof AtRule && $source instanceof AtRule) {
            $target->name = $source->name;
            $target->params = $source->params;
            $target->nodes = $source->nodes;
            if ($source->src !== null) {
                $target->src = $source->src;
            }
            if ($source->dst !== null) {
                $target->dst = $source->dst;
            }
            return $target;
        }
        if ($source->src === null) {
            $source->src = $target->src;
        }
        if ($source->dst === null) {
            $source->dst = $target->dst;
        }
        return $source;
    }

    public static function quoteAttributeValue(string $input): string
    {
        if (strpos($input, '=') !== false) {
            $parts = Segment::segment($input, '=');
            $attribute = array_shift($parts);
            $value = trim(implode('=', $parts), " \t\n\r\x0B\x0C");

            // If the value is already quoted, skip.
            if ($value !== '' && ($value[0] === "'" || $value[0] === '"')) {
                return $input;
            }

            // Handle case sensitivity flags on unescaped values
            if (strlen($value) > 1) {
                $trailingCharacter = $value[strlen($value) - 1];
                if (
                    $value[strlen($value) - 2] === ' ' &&
                    ($trailingCharacter === 'i' ||
                        $trailingCharacter === 'I' ||
                        $trailingCharacter === 's' ||
                        $trailingCharacter === 'S')
                ) {
                    return $attribute . '="' . substr($value, 0, -2) . '" ' . $trailingCharacter;
                }
            }

            return $attribute . '="' . $value . '"';
        }

        return $input;
    }

    /**
     * @param list<Node> $ast modified in place
     * @param list<Node> $nodes
     */
    public static function substituteAtSlot(array &$ast, array $nodes): void
    {
        Walk::walk($ast, static function ($node) use ($nodes) {
            // Replace `@slot` with rule nodes
            if ($node->kind() === 'at-rule' && $node->name === '@slot') {
                return WalkAction::replaceSkip($nodes);
            }

            // Wrap `@keyframes` and `@property` in `AtRoot` nodes
            elseif ($node->kind() === 'at-rule' && ($node->name === '@keyframes' || $node->name === '@property')) {
                return WalkAction::replaceSkip(AstUtil::atRoot([AstUtil::atRule($node->name, $node->params, $node->nodes)]));
            }

            return null;
        });
    }

    /**
     * @param list<Node> $ast modified in place
     * @return int `Features` flags
     */
    public static function substituteAtVariant(array &$ast, DesignSystem $designSystem): int
    {
        $features = Features::NONE;
        Walk::walk($ast, static function ($variantNode) use (&$features, $designSystem) {
            if ($variantNode->kind() !== 'at-rule' || $variantNode->name !== '@variant') {
                return null;
            }

            $nodes = [];
            $compoundVariants = Segment::segment($variantNode->params, ',');
            $last = count($compoundVariants) - 1;
            foreach ($compoundVariants as $idx => $compoundVariant) {
                // Starting with the `&` rule node
                //
                // Only clone the nodes when we have multiple compound variants to deal with. The last one can use the
                // original nodes. We do need unique AST nodes for sourcemap `dst` location information.
                $node = AstUtil::styleRule(
                    '&',
                    $idx === $last ? $variantNode->nodes : array_map([AstUtil::class, 'cloneAstNode'], $variantNode->nodes)
                );

                $stackedVariants = Segment::segment($compoundVariant, ':');
                for ($i = count($stackedVariants) - 1; $i >= 0; --$i) {
                    $variant = JsString::trim($stackedVariants[$i]);

                    if ($variant === '') {
                        throw new \Exception('Cannot use `@variant` with empty variant');
                    }

                    $variantAst = $designSystem->parseVariant($variant);
                    if ($variantAst === null) {
                        throw new \Exception('Cannot use `@variant` with unknown variant: ' . $variant);
                    }

                    $result = Compile::applyVariant($node, $variantAst, $designSystem->variants);
                    if ($result === false) {
                        throw new \Exception('Cannot use `@variant` with variant: ' . $variant);
                    }
                }

                if ($node->selector === '&') {
                    foreach ($node->nodes as $child) {
                        $nodes[] = $child;
                    }
                } else {
                    $nodes[] = $node;
                }
            }

            // Update the variant at-rule node, to be the `&` rule node(s)
            $features |= Features::VARIANTS;
            return WalkAction::replace($nodes);
        });
        return $features;
    }
}
