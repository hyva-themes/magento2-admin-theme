<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\V4\Ast\AtRule;
use Hyva\TwPhp\V4\Ast\Context;
use Hyva\TwPhp\V4\Ast\Node;
use Hyva\TwPhp\V4\Utils\BraceExpansion;
use Hyva\TwPhp\V4\Utils\Escape;
use Hyva\TwPhp\V4\Utils\Segment;
use Hyva\TwPhp\V4\Utils\TopologicalSort;

/**
 * Port of index.ts: `compile`, `compileAst`, `parseCss` and `__unstable__loadDesignSystem`.
 *
 * Options (all optional): `base` string, `from` string, `polyfills` int (Polyfills flags),
 * `loadModule` callable(string $id, string $base, string $hint): array{path:string,base:string,module:mixed},
 * `loadStylesheet` callable(string $id, string $base): array{path:string,base:string,content:string}.
 */
final class Engine
{
    private const IS_VALID_PREFIX = '/^[a-z]+$/';

    /**
     * @param array<string,mixed> $opts
     * @return CompileResult
     */
    public static function compile(string $css, array $opts = []): CompileResult
    {
        $ast = CssParser::parse($css, $opts['from'] ?? null);
        $api = self::compileAst($ast, $opts);
        return new CompileResult($api, $ast, $css, $opts);
    }

    /**
     * @param list<Node> $input
     * @param array<string,mixed> $opts
     */
    public static function compileAst(array $input, array $opts = []): CompileAstResult
    {
        $parsed = self::parseCss($input, $opts);
        return new CompileAstResult($parsed, $input, $opts);
    }

    /** @param array<string,mixed> $opts */
    public static function loadDesignSystem(string $css, array $opts = []): DesignSystem
    {
        $ast = CssParser::parse($css);
        return self::parseCss($ast, $opts)['designSystem'];
    }

    /**
     * Options: `base`, `from`, `polyfills`, `loadModule`, `loadStylesheet` (filesystem loader) and `stylesheetProvider`
     * ({@see StylesheetProvider}: asked first for every `@import`; may return parsed, import-resolved nodes).
     *
     * @param list<Node> $ast
     * @param array<string,mixed> $opts
     * @return array{designSystem:DesignSystem,ast:list<Node>,sources:list<array{base:string,pattern:string,negated:bool}>,root:mixed,utilitiesNode:?AtRule,features:int,inlineCandidates:list<string>}
     */
    public static function parseCss(array $ast, array $opts = []): array
    {
        $base = $opts['base'] ?? '';
        $from = $opts['from'] ?? null;
        $loadModule = $opts['loadModule'] ?? static function (): void {
            throw new \Exception('No `loadModule` function provided to `compile`');
        };
        $loadStylesheet = $opts['loadStylesheet'] ?? static function (): void {
            throw new \Exception('No `loadStylesheet` function provided to `compile`');
        };

        if (isset($opts['stylesheetProvider'])) {
            if (!$opts['stylesheetProvider'] instanceof StylesheetProvider) {
                throw new \InvalidArgumentException('`stylesheetProvider` must implement ' . StylesheetProvider::class . '.');
            }
            // the provider answers first, `loadStylesheet` (the filesystem loader) when it returns null
            $loadStylesheet = (new ProvidedStylesheets($opts['stylesheetProvider'], $loadStylesheet))->callable();
        }

        $features = Features::NONE;
        $ast = [new Context(['base' => $base], $ast)];

        $features |= AtImport::substituteAtImports($ast, $base, $loadStylesheet, 0, $from !== null);

        $important = null;
        $theme = new Theme();
        /** @var array<string,callable> $customVariants */
        $customVariants = [];
        /** @var array<string,array<string,true>> $customVariantDependencies */
        $customVariantDependencies = [];
        /** @var list<callable> $customUtilities */
        $customUtilities = [];
        $firstThemeRule = null;
        $utilitiesNode = null;
        $variantNodes = [];
        $sources = [];
        $inlineCandidates = [];
        $ignoredCandidates = [];
        $root = null;

        // handle at-rules
        Walk::walk($ast, static function ($node, $_ctx) use (
            &$features, &$important, $theme, &$customVariants, &$customVariantDependencies, &$customUtilities,
            &$firstThemeRule, &$utilitiesNode, &$variantNodes, &$sources, &$inlineCandidates, &$ignoredCandidates, &$root
        ) {
            if ($node->kind() !== 'at-rule') {
                return null;
            }
            $ctx = AstUtil::cssContext($_ctx);

            // find `@tailwind utilities` so it can later be replaced with the generated utility CSS
            if ($node->name === '@tailwind' && ($node->params === 'utilities' || strncmp($node->params, 'utilities', 9) === 0)) {
                // any additional `@tailwind utilities` nodes can be removed
                if ($utilitiesNode !== null) {
                    return WalkAction::replace([]);
                }

                // inside `@reference`, `@tailwind utilities` is treated as if it wasn't there
                if (!empty($ctx->context()['reference'])) {
                    return WalkAction::replace([]);
                }

                $params = Segment::segment($node->params, ' ');
                foreach ($params as $param) {
                    if (strncmp($param, 'source(', 7) === 0) {
                        $path = (string) substr($param, 7, -1);

                        // keyword: `source(none)`
                        if ($path === 'none') {
                            $root = $path;
                            continue;
                        }

                        // explicit path: `source('…')`
                        $first = $path === '' ? '' : $path[0];
                        $last = $path === '' ? '' : $path[strlen($path) - 1];
                        if (($first === '"' && $last !== '"') || ($first === "'" && $last !== "'") || ($first !== "'" && $first !== '"')) {
                            throw new \Exception('`source(…)` paths must be quoted.');
                        }

                        $c = $ctx->context();
                        $root = ['base' => $c['sourceBase'] ?? $c['base'] ?? null, 'pattern' => (string) substr($path, 1, -1)];
                    }
                }

                $utilitiesNode = $node;
                $features |= Features::UTILITIES;
            }

            // collect custom `@utility` at-rules
            if ($node->name === '@utility') {
                if ($ctx->parent() !== null) {
                    throw new \Exception('`@utility` cannot be nested.');
                }

                if (count($node->nodes) === 0) {
                    throw new \Exception('`@utility ' . $node->params . '` is empty. Utilities should include at least one property.');
                }

                $utility = CssUtility::createCssUtility($node);
                if ($utility === null) {
                    if (substr($node->params, -2) !== '-*') {
                        if (substr($node->params, -1) === '*') {
                            throw new \Exception('`@utility ' . $node->params . '` defines an invalid utility name. A functional utility must end in `-*`.');
                        } elseif (strpos($node->params, '*') !== false) {
                            throw new \Exception('`@utility ' . $node->params . '` defines an invalid utility name. The dynamic portion marked by `-*` must appear once at the end.');
                        }
                    }
                    throw new \Exception('`@utility ' . $node->params . '` defines an invalid utility name. Utilities should be alphanumeric and start with a lowercase letter.');
                }

                $customUtilities[] = $utility;
            }

            // collect paths from `@source` at-rules
            if ($node->name === '@source') {
                if (count($node->nodes) > 0) {
                    throw new \Exception('`@source` cannot have a body.');
                }
                if ($ctx->parent() !== null) {
                    throw new \Exception('`@source` cannot be nested.');
                }

                $not = false;
                $inline = false;
                $path = $node->params;

                if ($path !== '' && $path[0] === 'n' && strncmp($path, 'not ', 4) === 0) {
                    $not = true;
                    $path = (string) substr($path, 4);
                }

                if ($path !== '' && $path[0] === 'i' && strncmp($path, 'inline(', 7) === 0) {
                    $inline = true;
                    $path = \Hyva\TwPhp\V4\Utils\JsString::trim((string) substr($path, 7, -1));
                }

                $first = $path === '' ? '' : $path[0];
                $last = $path === '' ? '' : $path[strlen($path) - 1];
                if (($first === '"' && $last !== '"') || ($first === "'" && $last !== "'") || ($first !== "'" && $first !== '"')) {
                    throw new \Exception('`@source` paths must be quoted.');
                }

                $source = (string) substr($path, 1, -1);

                if ($inline) {
                    foreach (Segment::segment($source, ' ') as $s) {
                        foreach (BraceExpansion::expand($s) as $candidate) {
                            if ($not) {
                                $ignoredCandidates[] = $candidate;
                            } else {
                                $inlineCandidates[] = $candidate;
                            }
                        }
                    }
                } else {
                    $sources[] = ['base' => $ctx->context()['base'] ?? null, 'pattern' => $source, 'negated' => $not];
                }

                return WalkAction::replaceSkip([]);
            }

            // apply `@variant` at-rules
            if ($node->name === '@variant') {
                // legacy `@variant` at-rules containing `@slot` or without a body are a `@custom-variant`
                if ($ctx->parent() === null) {
                    // body-less `@variant`, e.g. `@variant foo (…);`
                    if (count($node->nodes) === 0) {
                        $node->name = '@custom-variant';
                    } else {
                        // using `@slot`
                        Walk::walk($node->nodes, static function ($child) use ($node) {
                            if ($child->kind() === 'at-rule' && $child->name === '@slot') {
                                $node->name = '@custom-variant';
                                return WalkAction::stop();
                            }
                            return null;
                        });

                        // no `@slot` found: this is still a regular `@variant` at-rule
                        if ($node->name === '@variant') {
                            $variantNodes[] = $node;
                        }
                    }
                } else {
                    // collect all `@variant` at-rules to replace them once all variants are registered
                    $variantNodes[] = $node;
                }
            }

            // register custom variants from `@custom-variant` at-rules
            if ($node->name === '@custom-variant') {
                if ($ctx->parent() !== null) {
                    throw new \Exception('`@custom-variant` cannot be nested.');
                }

                $parts = Segment::segment($node->params, ' ');
                $name = $parts[0];
                $selector = $parts[1] ?? null;

                if (!preg_match(Variants::IS_VALID_VARIANT_NAME, $name)) {
                    throw new \Exception('`@custom-variant ' . $name . '` defines an invalid variant name. Variants should only contain alphanumeric, dashes, or underscore characters and start with a lowercase letter or number.');
                }

                if (count($node->nodes) > 0 && $selector !== null && $selector !== '') {
                    throw new \Exception('`@custom-variant ' . $name . '` cannot have both a selector and a body.');
                }

                // variants with a selector, but without a body, e.g. `@custom-variant hocus (&:hover, &:focus);`
                if (count($node->nodes) === 0) {
                    if ($selector === null || $selector === '') {
                        throw new \Exception('`@custom-variant ' . $name . '` has no selector or body.');
                    }

                    $selectors = Segment::segment((string) substr($selector, 1, -1), ',');
                    $invalid = $selectors === [];
                    foreach ($selectors as $s) {
                        if (trim($s) === '') {
                            $invalid = true;
                        }
                    }
                    if ($invalid) {
                        throw new \Exception('`@custom-variant ' . $name . ' (' . implode(',', $selectors) . ')` selector is invalid.');
                    }

                    $atRuleParams = [];
                    $styleRuleSelectors = [];
                    foreach ($selectors as $s) {
                        $s = trim($s);
                        if ($s !== '' && $s[0] === '@') {
                            $atRuleParams[] = $s;
                        } else {
                            $styleRuleSelectors[] = $s;
                        }
                    }

                    $customVariants[$name] = static function (DesignSystem $designSystem) use ($name, $styleRuleSelectors, $atRuleParams): void {
                        $designSystem->variants->static(
                            $name,
                            static function ($r) use ($styleRuleSelectors, $atRuleParams) {
                                $nodes = [];
                                if (count($styleRuleSelectors) > 0) {
                                    $nodes[] = AstUtil::styleRule(implode(', ', $styleRuleSelectors), $r->nodes);
                                }
                                foreach ($atRuleParams as $s) {
                                    $nodes[] = AstUtil::rule($s, $r->nodes);
                                }
                                $r->nodes = $nodes;
                                return null;
                            },
                            ['compounds' => Variants::compoundsForSelectors(array_merge($styleRuleSelectors, $atRuleParams))]
                        );
                    };
                    $customVariantDependencies[$name] = [];
                } else {
                    // variants without a selector, but with a body
                    $dependencies = [];
                    Walk::walk($node->nodes, static function ($child) use (&$dependencies) {
                        if ($child->kind() === 'at-rule' && $child->name === '@variant') {
                            $dependencies[$child->params] = true;
                        }
                        return null;
                    });

                    $customVariants[$name] = static function (DesignSystem $designSystem) use ($name, $node): void {
                        $designSystem->variants->fromAst($name, $node->nodes, $designSystem);
                    };
                    $customVariantDependencies[$name] = array_map('strval', array_keys($dependencies));
                }

                // remove the `@custom-variant` at-rule so it's not included in the compiled CSS
                return WalkAction::replaceSkip([]);
            }

            if ($node->name === '@media') {
                $params = Segment::segment($node->params, ' ');
                $unknownParams = [];

                foreach ($params as $param) {
                    // `@media source(…)`
                    if (strncmp($param, 'source(', 7) === 0) {
                        $path = (string) substr($param, 7, -1);

                        Walk::walk($node->nodes, static function ($child) use ($path, $ctx) {
                            if ($child->kind() !== 'at-rule') {
                                return null;
                            }
                            if ($child->name === '@tailwind' && $child->params === 'utilities') {
                                $child->params .= ' source(' . $path . ')';
                                return WalkAction::replaceStop([
                                    new Context(['sourceBase' => $ctx->context()['base'] ?? null], [$child]),
                                ]);
                            }
                            return null;
                        });
                    }

                    // `@media theme(…)`: `@import "tailwindcss" theme(reference)` becomes `@media theme(reference) { … }`
                    elseif (strncmp($param, 'theme(', 6) === 0) {
                        $themeParams = (string) substr($param, 6, -1);
                        $hasReference = strpos($themeParams, 'reference') !== false;

                        Walk::walk($node->nodes, static function ($child) use ($hasReference, $themeParams) {
                            if ($child->kind() === 'context') {
                                return null;
                            }
                            if ($child->kind() !== 'at-rule') {
                                if ($hasReference) {
                                    throw new \Exception("Files imported with `@import \"…\" theme(reference)` must only contain `@theme` blocks.\nUse `@reference \"…\";` instead.");
                                }
                                return WalkAction::continue();
                            }
                            if ($child->name === '@theme') {
                                $child->params .= ' ' . $themeParams;
                                return WalkAction::skip();
                            }
                            return null;
                        });
                    }

                    // `@media prefix(…)`: `@import "tailwindcss" prefix(ident)` configures a theme prefix
                    elseif (strncmp($param, 'prefix(', 7) === 0) {
                        $prefix = (string) substr($param, 7, -1);

                        Walk::walk($node->nodes, static function ($child) use ($prefix) {
                            if ($child->kind() !== 'at-rule') {
                                return null;
                            }
                            if ($child->name === '@theme') {
                                $child->params .= ' prefix(' . $prefix . ')';
                                return WalkAction::skip();
                            }
                            return null;
                        });
                    }

                    // important
                    elseif ($param === 'important') {
                        $important = true;
                    }

                    // `@import "…" reference`
                    elseif ($param === 'reference') {
                        $node->nodes = [new Context(['reference' => true], $node->nodes)];
                    } else {
                        $unknownParams[] = $param;
                    }
                }

                if (count($unknownParams) > 0) {
                    $node->params = implode(' ', $unknownParams);
                } elseif (count($params) > 0) {
                    return WalkAction::replace($node->nodes);
                }

                return WalkAction::continue();
            }

            // handle `@theme`
            if ($node->name === '@theme') {
                [$themeOptions, $themePrefix] = self::parseThemeOptions($node->params);

                $features |= Features::AT_THEME;

                if (!empty($ctx->context()['reference'])) {
                    $themeOptions |= ThemeOptions::REFERENCE;
                }

                if ($themePrefix !== null && $themePrefix !== '') {
                    if (!preg_match(self::IS_VALID_PREFIX, $themePrefix)) {
                        throw new \Exception('The prefix "' . $themePrefix . '" is invalid. Prefixes must be lowercase ASCII letters (a-z) only.');
                    }
                    $theme->prefix = $themePrefix;
                }

                // record all custom properties in the `@theme` declaration
                Walk::walk($node->nodes, static function ($child) use ($theme, $themeOptions, $node) {
                    // collect `@keyframes` rules to re-insert with theme variables later (the `@theme` rule is removed)
                    if ($child->kind() === 'at-rule' && $child->name === '@keyframes') {
                        $theme->addKeyframes($child);
                        return WalkAction::skip();
                    }

                    if ($child->kind() === 'comment') {
                        return null;
                    }
                    if ($child->kind() === 'declaration' && strncmp($child->property, '--', 2) === 0) {
                        $theme->add(Escape::unescape($child->property), $child->value ?? '', $themeOptions, $child->src);
                        return null;
                    }

                    $lines = explode("\n", AstUtil::toCss([AstUtil::atRule($node->name, $node->params, [$child])]));
                    $all = count($lines);
                    foreach ($lines as $idx => $line) {
                        $lines[$idx] = ($idx === 0 || $idx >= $all - 2 ? ' ' : '>') . ' ' . $line;
                    }
                    $snippet = implode("\n", $lines);

                    throw new \Exception("`@theme` blocks must only contain custom properties or `@keyframes`.\n\n" . $snippet);
                });

                // keep a reference to the first `@theme` rule to update with the full theme later; delete any others
                if ($firstThemeRule === null) {
                    $firstThemeRule = AstUtil::styleRule(':root, :host', []);
                    $firstThemeRule->src = $node->src;
                    return WalkAction::replaceSkip($firstThemeRule);
                }
                return WalkAction::replaceSkip([]);
            }

            return null;
        });

        $designSystem = DesignSystem::build($theme);
        $designSystem->utilitiesSrc = $utilitiesNode !== null ? $utilitiesNode->src : null;

        if ($important) {
            $designSystem->important = $important;
        }

        foreach ($ignoredCandidates as $candidate) {
            $designSystem->invalidCandidates[$candidate] = true;
        }

        // hooks from the backwards-compatibility layer (JS plugins and configs)
        $features |= Compat\ApplyCompatHooks::apply([
            'designSystem' => $designSystem,
            'base' => $base,
            'ast' => &$ast,
            'loadModule' => $loadModule,
            'sources' => &$sources,
        ]);

        foreach (array_keys($customVariants) as $name) {
            // pre-register the variant so its position in the variant list follows the order in the CSS
            $designSystem->variants->static((string) $name, static function () {
                return null;
            });
        }

        // register custom variants in order
        $order = TopologicalSort::topologicalSort($customVariantDependencies, static function (array $path, string $start): void {
                $nodes = [];
                foreach ($path as $idx => $name) {
                    $nodes[] = AstUtil::atRule('@custom-variant', $name, [AstUtil::atRule('@variant', $path[$idx + 1] ?? $start, [])]);
                }
                $output = AstUtil::toCss($nodes);
                $output = str_replace(';', ' { … }', $output);
                $needle = '@custom-variant ' . $start . ' {';
                $pos = strpos($output, $needle);
                if ($pos !== false) {
                    $output = substr($output, 0, $pos) . '@custom-variant ' . $start . ' { /* ← */' . substr($output, $pos + strlen($needle));
                }
                throw new \Exception("Circular dependency detected in custom variants:\n\n" . $output);
        });
        foreach ($order as $variant) {
            if (isset($customVariants[$variant])) {
                ($customVariants[$variant])($designSystem);
            }
        }

        foreach ($customUtilities as $customUtility) {
            $customUtility($designSystem);
        }

        // output the final set of theme variables at the position of the first `@theme` rule
        if ($firstThemeRule !== null) {
            $nodes = [];

            foreach ($designSystem->theme->entries() as $key => $value) {
                if ($value->options & ThemeOptions::REFERENCE) {
                    continue;
                }
                $d = AstUtil::decl(Escape::escape((string) $key), $value->value);
                $d->src = $value->src;
                $nodes[] = $d;
            }

            foreach ($designSystem->theme->getKeyframes() as $keyframes) {
                // wrap `@keyframes` in `AtRoot` so they are hoisted out of `:root` when printing; pushed at the top level
                // so that an eventual `@reference` does not cut it out
                $ast[] = AstUtil::context(['theme' => true], [AstUtil::atRoot([$keyframes])]);
            }

            $firstThemeRule->nodes = [AstUtil::context(['theme' => true], $nodes)];
        }

        $features |= CreateVariants::substituteAtVariant($ast, $designSystem);
        $features |= CssFunctions::substituteFunctions($ast, $designSystem);
        $features |= Apply::substituteAtApply($ast, $designSystem);

        // replace the `@tailwind utilities` node with a context since it prints its children directly
        $utilitiesContext = null;
        if ($utilitiesNode !== null) {
            $utilitiesContext = new Context([], []);
            $target = $utilitiesNode;
            Walk::walk($ast, static function ($n) use ($target, $utilitiesContext) {
                if ($n === $target) {
                    return WalkAction::replaceStop($utilitiesContext);
                }
                return null;
            });
        }

        // remove `@utility`: it couldn't be replaced before because nested `@apply` had to be handled first
        Walk::walk($ast, static function ($node) {
            if ($node->kind() !== 'at-rule') {
                return null;
            }
            if ($node->name === '@utility') {
                return WalkAction::replace([]);
            }
            // `@utility` has to be top-level: there is no need to traverse nested trees
            return WalkAction::skip();
        });

        return [
            'designSystem' => $designSystem,
            'ast' => $ast,
            'sources' => $sources,
            'root' => $root,
            'utilitiesNode' => $utilitiesNode,
            'utilitiesContext' => $utilitiesContext,
            'features' => $features,
            'inlineCandidates' => $inlineCandidates,
        ];
    }

    /** @return array{0:int,1:?string} */
    private static function parseThemeOptions(string $params): array
    {
        $options = ThemeOptions::NONE;
        $prefix = null;

        foreach (Segment::segment($params, ' ') as $option) {
            if ($option === 'reference') {
                $options |= ThemeOptions::REFERENCE;
            } elseif ($option === 'inline') {
                $options |= ThemeOptions::INLINE;
            } elseif ($option === 'default') {
                $options |= ThemeOptions::DEFAULT;
            } elseif ($option === 'static') {
                $options |= ThemeOptions::STATIC;
            } elseif (strncmp($option, 'prefix(', 7) === 0 && substr($option, -1) === ')') {
                $prefix = (string) substr($option, 7, -1);
            }
        }

        return [$options, $prefix];
    }
}
