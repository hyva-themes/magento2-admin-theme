<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\V4\Ast\AtRoot;
use Hyva\TwPhp\V4\Ast\AtRule;
use Hyva\TwPhp\V4\Ast\Comment;
use Hyva\TwPhp\V4\Ast\Context;
use Hyva\TwPhp\V4\Ast\Declaration;
use Hyva\TwPhp\V4\Ast\Node;
use Hyva\TwPhp\V4\Ast\StyleRule;
use Hyva\TwPhp\V4\Utils\Variables;

/**
 * Implementation of `optimizeAst` (see {@see AstUtil::optimizeAst}).
 *
 * The TypeScript keys maps on JavaScript arrays (`DefaultMap<AstNode[], Set<Declaration>>`) and later mutates them
 * (`parent.splice(…)`), relying on array identity: an array that was replaced (`nodes = nodes.filter(…)`,
 * `newAst.concat(…)`) is no longer the one in the tree. PHP arrays are values, so every list that transform() fills gets
 * an id and is registered in `$lists` BY REFERENCE; live lists are bound by reference into the tree nodes.
 */
final class AstOptimizer
{
    /** @var DesignSystem */
    private $designSystem;
    /** @var int */
    private $polyfills;

    /** @var int */
    private $listCounter = 0;
    /** @var array<int,array<mixed>> list id => list (references) */
    private $lists = [];
    /** @var array<int,int> rule node object id => id of the list bound to its `nodes` */
    private $ruleLists = [];

    /** @var list<Node> */
    private $atRoots = [];
    /** @var array<string,bool> */
    private $seenAtProperties = [];
    /** @var array<int,array<int,Declaration>> list id => object id => declaration */
    private $cssThemeVariables = [];
    /** @var array<int,array<int,Declaration>> */
    private $colorMixDeclarations = [];
    /** @var array<int,AtRule> */
    private $keyframes = [];
    /** @var array<string,bool> */
    private $usedKeyframeNames = [];

    /** @var list<Declaration> */
    private $propertyFallbacksRoot = [];
    /** @var list<Declaration> */
    private $propertyFallbacksUniversal = [];

    /** @var array<string,array<string,bool>> */
    private $variableDependencies = [];

    /** @param DesignSystem $designSystem */
    public function __construct($designSystem, int $polyfills)
    {
        $this->designSystem = $designSystem;
        $this->polyfills = $polyfills;
    }

    /**
     * @param array<mixed> $list
     */
    private function register(array &$list): int
    {
        $id = ++$this->listCounter;
        $this->lists[$id] = &$list;

        return $id;
    }

    /** @param mixed $v a context value (`string|bool`), JavaScript truthiness */
    private static function truthy($v): bool
    {
        return $v !== null && $v !== false && $v !== '';
    }

    /**
     * @param list<Node> $ast
     * @return list<Node>
     */
    public function run(array $ast): array
    {
        $designSystem = $this->designSystem;
        $polyfills = $this->polyfills;

        $newAst = [];
        $newAstId = $this->register($newAst);
        foreach ($ast as $node) {
            $this->transform($node, $newAst, $newAstId, [], 0);
        }

        // Remove unused theme variables
        $theme = $designSystem->theme;
        foreach ($this->cssThemeVariables as $parentId => $declarations) {
            foreach ($declarations as $declaration) {
                // Find out if a variable is either used directly or if any of the variables referencing it is used.
                $seenVariables = [];
                $variableUsed = $this->isVariableUsed($declaration->property, $theme, $seenVariables);
                if ($variableUsed) {
                    if (strncmp($declaration->property, $theme->prefixKey('--animate-'), strlen($theme->prefixKey('--animate-'))) === 0) {
                        foreach (self::extractKeyframeNames((string) $declaration->value) as $keyframeName) {
                            $this->usedKeyframeNames[$keyframeName] = true;
                        }
                    }

                    continue;
                }

                // Remove the declaration (from its parent)
                $idx = array_search($declaration, $this->lists[$parentId], true);
                array_splice($this->lists[$parentId], $idx === false ? -1 : $idx, 1);

                // If the parent is now empty, remove it and any `@layer` rules above it from the AST
                if ($this->lists[$parentId] === []) {
                    $path = $this->findRuleOfList($newAst, $parentId);

                    if ($path === null || $path === []) {
                        continue 2;
                    }

                    // Add the root of the AST so we can delete from the top-level
                    $root = new AtRoot([]);
                    $root->nodes = &$newAst;
                    array_unshift($path, $root);

                    // Remove nodes from the parent as long as the parent is empty otherwise and consist of only
                    // @layer rules
                    while (true) {
                        $nodeToRemove = array_pop($path);
                        if ($nodeToRemove === null) {
                            break;
                        }

                        if ($path === []) {
                            break;
                        }
                        $removeFrom = $path[count($path) - 1];
                        if (!($removeFrom instanceof AtRoot) && !($removeFrom instanceof AtRule)) {
                            break;
                        }

                        $idx = array_search($nodeToRemove, $removeFrom->nodes, true);
                        if ($idx === false) {
                            break;
                        }

                        array_splice($removeFrom->nodes, $idx, 1);
                    }

                    continue 2;
                }
            }
        }

        // Remove unused keyframes
        foreach ($this->keyframes as $keyframe) {
            if (!isset($this->usedKeyframeNames[$keyframe->params])) {
                $idx = array_search($keyframe, $this->atRoots, true);
                array_splice($this->atRoots, $idx === false ? -1 : $idx, 1);
            }
        }

        // (a new array: the list registered for `$newAst` stays as it was, like in the original)
        $result = array_merge($newAst, $this->atRoots);

        // Fallbacks
        // Create fallback values for usages of the `color-mix(…)` function that reference variables found in the
        // theme config.
        if ($polyfills & Polyfills::COLOR_MIX) {
            foreach ($this->colorMixDeclarations as $parentId => $declarations) {
                foreach ($declarations as $declaration) {
                    $idx = array_search($declaration, $this->lists[$parentId], true);
                    // If the declaration is no longer present, we don't need to create a polyfill anymore
                    if ($idx === false || $declaration->value === null) {
                        continue;
                    }

                    $valueAst = ValueParser::parse($declaration->value);
                    $requiresPolyfill = false;
                    $this->walkValue($valueAst, function (array &$node) use (&$requiresPolyfill, $designSystem) {
                        if ($node['kind'] !== 'function' || $node['value'] !== 'color-mix') {
                            return null;
                        }

                        $containsUnresolvableVars = false;
                        $containsCurrentcolor = false;
                        $this->walkValue($node['nodes'], function (array &$child) use (&$containsUnresolvableVars, &$containsCurrentcolor, &$requiresPolyfill, $designSystem) {
                            if ($child['kind'] === 'word' && strtolower($child['value']) === 'currentcolor') {
                                $containsCurrentcolor = true;
                                $requiresPolyfill = true;
                                return null;
                            }

                            $varNode = $child;
                            $inlinedColor = null;
                            $seenVariables = [];
                            do {
                                if ($varNode['kind'] !== 'function' || $varNode['value'] !== 'var') {
                                    return null;
                                }
                                $firstChild = $varNode['nodes'][0] ?? null;
                                if ($firstChild === null || $firstChild['kind'] !== 'word') {
                                    return null;
                                }

                                $variableName = $firstChild['value'];

                                if (isset($seenVariables[$variableName])) {
                                    $containsUnresolvableVars = true;
                                    return null;
                                }

                                $seenVariables[$variableName] = true;

                                $requiresPolyfill = true;

                                $inlinedColor = $designSystem->theme->resolveValue(null, [$firstChild['value']]);
                                if ($inlinedColor === null || $inlinedColor === '') {
                                    $containsUnresolvableVars = true;
                                    return null;
                                }
                                if (strtolower($inlinedColor) === 'currentcolor') {
                                    $containsCurrentcolor = true;
                                    return null;
                                }

                                if (strncmp($inlinedColor, 'var(', 4) === 0) {
                                    $subAst = ValueParser::parse($inlinedColor);
                                    $varNode = $subAst[0] ?? null;
                                } else {
                                    $varNode = null;
                                }
                            } while ($varNode !== null);

                            return [ValueParser::word($inlinedColor)];
                        });

                        if ($containsUnresolvableVars || $containsCurrentcolor) {
                            $separatorIndex = -1;
                            foreach ($node['nodes'] as $k => $n) {
                                if ($n['kind'] === 'separator' && strpos(CssParser::trim($n['value']), ',') !== false) {
                                    $separatorIndex = $k;
                                    break;
                                }
                            }
                            if ($separatorIndex === -1) {
                                return null;
                            }
                            $firstColorValue = count($node['nodes']) > $separatorIndex ? ($node['nodes'][$separatorIndex + 1] ?? null) : null;
                            if ($firstColorValue === null) {
                                return null;
                            }

                            return [$firstColorValue];
                        } elseif ($requiresPolyfill) {
                            // Change the colorspace to `srgb` since the fallback values should not be represented as
                            // `oklab(…)` functions again as their support in Safari <16 is very limited.
                            $colorspace = &$node['nodes'][2];
                            if (
                                isset($colorspace['kind'])
                                && $colorspace['kind'] === 'word'
                                && ($colorspace['value'] === 'oklab'
                                    || $colorspace['value'] === 'oklch'
                                    || $colorspace['value'] === 'lab'
                                    || $colorspace['value'] === 'lch')
                            ) {
                                $colorspace['value'] = 'srgb';
                            }
                            // (with fewer than three nodes the reference leaves a `null` entry behind and the walk fails on it;
                            // see docs/TAILWIND-4.3-PORT.md, section 7)
                            unset($colorspace);
                        }

                        return null;
                    });
                    if (!$requiresPolyfill) {
                        continue;
                    }

                    $fallback = new Declaration($declaration->property, ValueParser::toCss($valueAst), $declaration->important);
                    $fallback->src = $declaration->src;
                    $fallback->dst = $declaration->dst;
                    $colorMixQuery = AstUtil::rule('@supports (color: color-mix(in lab, red, red))', [$declaration]);
                    $colorMixQuery->src = $declaration->src;
                    array_splice($this->lists[$parentId], $idx, 1, [$fallback, $colorMixQuery]);
                }
            }
        }

        if ($polyfills & Polyfills::AT_PROPERTY) {
            $fallbackAst = [];

            if ($this->propertyFallbacksRoot !== []) {
                $wrapper = AstUtil::rule(':root, :host', $this->propertyFallbacksRoot);
                $wrapper->src = $this->propertyFallbacksRoot[0]->src;
                $fallbackAst[] = $wrapper;
            }

            if ($this->propertyFallbacksUniversal !== []) {
                $wrapper = AstUtil::rule('*, ::before, ::after, ::backdrop', $this->propertyFallbacksUniversal);
                $wrapper->src = $this->propertyFallbacksUniversal[0]->src;
                $fallbackAst[] = $wrapper;
            }

            if ($fallbackAst !== []) {
                // Insert an empty `@layer properties;` at the beginning of the document. We need to place it after
                // eventual external imports as `lightningcss` would otherwise move the content into the same place.
                $firstValidNodeIndex = -1;
                foreach ($result as $k => $node) {
                    // License comments
                    if ($node instanceof Comment) {
                        continue;
                    }

                    if ($node instanceof AtRule) {
                        // Charset
                        if ($node->name === '@charset') {
                            continue;
                        }

                        // External imports
                        if ($node->name === '@import') {
                            continue;
                        }
                    }

                    $firstValidNodeIndex = $k;
                    break;
                }

                $layerPropertiesStatement = AstUtil::atRule('@layer', 'properties', []);
                $layerPropertiesStatement->src = $fallbackAst[0]->src;

                array_splice(
                    $result,
                    $firstValidNodeIndex < 0 ? count($result) : $firstValidNodeIndex,
                    0,
                    [$layerPropertiesStatement]
                );

                $block = AstUtil::rule('@layer properties', [
                    AstUtil::atRule(
                        '@supports',
                        // We can't write a supports query for `@property` directly so we have to test for features
                        // that are added around the same time in Mozilla and Safari.
                        '((-webkit-hyphens: none) and (not (margin-trim: inline))) or ((-moz-orient: inline) and (not (color:rgb(from red r g b))))',
                        $fallbackAst
                    ),
                ]);

                $block->src = $fallbackAst[0]->src;
                $block->nodes[0]->src = $fallbackAst[0]->src;

                $result[] = $block;
            }
        }

        // Drop the references into the tree (a reference with refcount 1 behaves like a plain value again).
        unset($root);
        $this->lists = [];
        $this->ruleLists = [];

        return NestingHandler::handle($result);
    }

    /**
     * @param array<mixed> $parent list the result is pushed to
     * @param array<string,string|bool> $context
     */
    private function transform(Node $node, array &$parent, int $parentId, array $context, int $depth): void
    {
        // Declaration
        if ($node instanceof Declaration) {
            if ($node->property === '--tw-sort' || $node->value === null) {
                return;
            }

            $isCustomProperty = strncmp($node->property, '--', 2) === 0;

            // Track variables defined in `@theme`
            if (isset($context['theme']) && self::truthy($context['theme']) && $isCustomProperty) {
                // Variables that resolve to `initial` should never be emitted. This can happen because of the
                // `--theme(…)` being used and evaluated lazily
                if ($node->value === 'initial') {
                    $node->value = null;
                    return;
                }

                if (!(isset($context['keyframes']) && self::truthy($context['keyframes']))) {
                    $this->cssThemeVariables[$parentId][spl_object_id($node)] = $node;
                }
            }

            // Track used CSS variables
            if (strpos($node->value, 'var(') !== false) {
                // Declaring another variable does not count as usage. Instead, we mark the relationship
                if (isset($context['theme']) && self::truthy($context['theme']) && $isCustomProperty) {
                    foreach (Variables::extractUsedVariables($node->value) as $variable) {
                        $this->variableDependencies[$variable][$node->property] = true;
                    }
                } else {
                    $this->designSystem->trackUsedVariables($node->value);
                }
            }

            // Track used animation names
            if ($node->property === 'animation') {
                foreach (self::extractKeyframeNames($node->value) as $keyframeName) {
                    $this->usedKeyframeNames[$keyframeName] = true;
                }
            }

            // Create fallback values for usages of the `color-mix(…)` function that reference variables found in the
            // theme config.
            if (
                ($this->polyfills & Polyfills::COLOR_MIX)
                && !(isset($context['supportsColorMix']) && self::truthy($context['supportsColorMix']))
                && !(isset($context['keyframes']) && self::truthy($context['keyframes']))
                && strpos($node->value, 'color-mix(') !== false
            ) {
                $this->colorMixDeclarations[$parentId][spl_object_id($node)] = $node;
            }

            $parent[] = $node;
        }

        // Rule
        elseif ($node instanceof StyleRule) {
            $nodes = [];
            $id = $this->register($nodes);

            foreach ($node->nodes as $child) {
                $this->transform($child, $nodes, $id, $context, $depth + 1);
            }

            if ($nodes !== []) {
                $copy = new StyleRule($node->selector, []);
                // the very list that children were registered on
                $copy->nodes = &$nodes;
                $this->ruleLists[spl_object_id($copy)] = $id;
                $copy->src = $node->src;
                $copy->dst = $node->dst;
                $parent[] = $copy;
            }
        }

        // AtRule `@property`
        elseif ($node instanceof AtRule && $node->name === '@property' && $depth === 0) {
            // Don't output duplicate `@property` rules
            if (isset($this->seenAtProperties[$node->params])) {
                return;
            }

            // Collect fallbacks for `@property` rules for Firefox support We turn these into rules on `:root` or `*`
            // and some pseudo-elements based on the value of `inherits`
            if ($this->polyfills & Polyfills::AT_PROPERTY) {
                $property = $node->params;
                $initialValue = null;
                $inherits = false;

                foreach ($node->nodes as $prop) {
                    if (!($prop instanceof Declaration)) {
                        continue;
                    }
                    if ($prop->property === 'initial-value') {
                        $initialValue = $prop->value;
                    } elseif ($prop->property === 'inherits') {
                        $inherits = $prop->value === 'true';
                    }
                }

                $fallback = AstUtil::decl($property, $initialValue ?? 'initial');
                $fallback->src = $node->src;

                if ($inherits) {
                    $this->propertyFallbacksRoot[] = $fallback;
                } else {
                    $this->propertyFallbacksUniversal[] = $fallback;
                }
            }

            $this->seenAtProperties[$node->params] = true;

            $copy = new AtRule($node->name, $node->params, []);
            $copy->src = $node->src;
            $copy->dst = $node->dst;
            $id = ++$this->listCounter;
            $this->lists[$id] = &$copy->nodes;
            foreach ($node->nodes as $child) {
                $this->transform($child, $copy->nodes, $id, $context, $depth + 1);
            }
            $parent[] = $copy;
        }

        // AtRule
        elseif ($node instanceof AtRule) {
            if ($node->name === '@keyframes') {
                $context['keyframes'] = true;
            } elseif ($node->name === '@supports' && strpos($node->params, 'color-mix(') !== false) {
                $context['supportsColorMix'] = true;
            }

            $copy = new AtRule($node->name, $node->params, []);
            $copy->src = $node->src;
            $copy->dst = $node->dst;
            $id = ++$this->listCounter;
            $this->lists[$id] = &$copy->nodes;
            foreach ($node->nodes as $child) {
                $this->transform($child, $copy->nodes, $id, $context, $depth + 1);
            }

            // Only track `@keyframes` that could be removed, when they were defined inside of a `@theme`.
            if ($node->name === '@keyframes' && isset($context['theme']) && self::truthy($context['theme'])) {
                $this->keyframes[spl_object_id($copy)] = $copy;
            }

            if (
                $copy->nodes !== []
                || $copy->name === '@layer'
                || $copy->name === '@charset'
                || $copy->name === '@custom-media'
                || $copy->name === '@namespace'
                || $copy->name === '@import'
                || $copy->name === '@apply'
            ) {
                $parent[] = $copy;
            }
        }

        // AtRoot
        elseif ($node instanceof AtRoot) {
            foreach ($node->nodes as $child) {
                $newParent = [];
                $id = $this->register($newParent);
                $this->transform($child, $newParent, $id, $context, 0);
                foreach ($newParent as $c) {
                    $this->atRoots[] = $c;
                }
            }
        }

        // Context
        elseif ($node instanceof Context) {
            // Remove reference imports from printing
            if (isset($node->context['reference']) && self::truthy($node->context['reference'])) {
                return;
            }

            $merged = $node->context + $context;
            foreach ($node->nodes as $child) {
                $this->transform($child, $parent, $parentId, $merged, $depth);
            }
        }

        // Comment
        elseif ($node instanceof Comment) {
            $parent[] = $node;
        }
    }

    /**
     * `findNode(ast, node => node.kind === 'rule' && node.nodes === parent)`: path to the rule bound to the list.
     *
     * @param list<Node> $ast
     * @return list<object>|null
     */
    private function findRuleOfList(array &$ast, int $listId): ?array
    {
        $foundPath = [];
        Walk::walk($ast, function ($node, VisitContext $ctx) use ($listId, &$foundPath) {
            if ($node instanceof StyleRule && ($this->ruleLists[spl_object_id($node)] ?? null) === $listId) {
                $foundPath = $ctx->path();
                $foundPath[] = $node;

                return WalkAction::stop();
            }

            return null;
        });

        return $foundPath;
    }

    /**
     * Find out if a variable is either used directly or if any of the variables that depend on it are used.
     *
     * @param array<string,bool> $alreadySeenVariables
     */
    private function isVariableUsed(string $variable, Theme $theme, array &$alreadySeenVariables): bool
    {
        // Break recursions when visiting a variable twice
        if (isset($alreadySeenVariables[$variable])) {
            return true;
        }
        $alreadySeenVariables[$variable] = true;

        $options = $theme->getOptions($variable);
        if ($options & (ThemeOptions::STATIC | ThemeOptions::USED)) {
            return true;
        }

        foreach ($this->variableDependencies[$variable] ?? [] as $dependency => $_) {
            if ($this->isVariableUsed((string) $dependency, $theme, $alreadySeenVariables)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private static function extractKeyframeNames(string $value): array
    {
        $parts = preg_split('/[\s,]+/u', $value);
        if ($parts === false) {
            $parts = preg_split('/[\s,]+/', $value);
        }

        return $parts === false ? [$value] : $parts;
    }

    /**
     * Enter-only `walk` over value-parser nodes (plain arrays). `$enter` gets the node by reference and returns null
     * (continue) or a list of nodes that replaces it (and is visited again, like `WalkAction.Replace`).
     *
     * @param array<mixed> $nodes
     */
    private function walkValue(array &$nodes, callable $enter): void
    {
        for ($i = 0; $i < count($nodes);) {
            $replacement = $enter($nodes[$i]);
            if ($replacement !== null) {
                array_splice($nodes, $i, 1, $replacement);
                continue;
            }
            if (isset($nodes[$i]['nodes']) && $nodes[$i]['nodes'] !== []) {
                $this->walkValue($nodes[$i]['nodes'], $enter);
            }
            $i++;
        }
    }
}
