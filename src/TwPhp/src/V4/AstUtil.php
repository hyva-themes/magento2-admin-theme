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

/**
 * Port of `ast.ts`: node constructors, `cloneAstNode`, `cssContext`, `optimizeAst` and `toCss`.
 * (The node classes themselves live in `Hyva\TwPhp\V4\Ast\`.)
 */
final class AstUtil
{
    /** @param list<Node> $nodes */
    public static function styleRule(string $selector, array $nodes = []): StyleRule
    {
        return new StyleRule($selector, $nodes);
    }

    /** @param list<Node> $nodes */
    public static function atRule(string $name, string $params = '', array $nodes = []): AtRule
    {
        return new AtRule($name, $params, $nodes);
    }

    /**
     * @param list<Node> $nodes
     * @return StyleRule|AtRule
     */
    public static function rule(string $selector, array $nodes = [])
    {
        if ($selector !== '' && $selector[0] === '@') {
            return CssParser::parseAtRule($selector, $nodes);
        }

        return new StyleRule($selector, $nodes);
    }

    /** @param string|null $value null = JavaScript `undefined` */
    public static function decl(string $property, ?string $value, bool $important = false): Declaration
    {
        return new Declaration($property, $value, $important);
    }

    public static function comment(string $value): Comment
    {
        return new Comment($value);
    }

    /**
     * @param array<string,string|bool> $context
     * @param list<Node> $nodes
     */
    public static function context(array $context, array $nodes): Context
    {
        return new Context($context, $nodes);
    }

    /** @param list<Node> $nodes */
    public static function atRoot(array $nodes): AtRoot
    {
        return new AtRoot($nodes);
    }

    /** Deep copy (children are cloned by the node classes' `__clone`; `src`/`dst` locations are shared like in JS). */
    public static function cloneAstNode(Node $node): Node
    {
        return clone $node;
    }

    /**
     * `handleNesting`: flattens nested rules and hoists at-rules (the part of `optimizeAst` that used to be Lightning CSS's job).
     *
     * @param list<Node> $ast
     * @return list<Node>
     */
    public static function handleNesting(array $ast): array
    {
        return NestingHandler::handle($ast);
    }

    public static function cssContext(VisitContext $ctx): CssVisitContext
    {
        return new CssVisitContext($ctx);
    }

    /**
     * Optimize the AST for printing where all the special nodes that require custom handling are handled such that
     * the printing is a 1-to-1 transformation.
     *
     * @param list<Node> $ast
     * @param DesignSystem $designSystem needs a public `theme` (Theme) and `trackUsedVariables(string)`
     * @param int $polyfills bit flags of {@see Polyfills}
     * @return list<Node>
     */
    public static function optimizeAst(array $ast, $designSystem, int $polyfills = Polyfills::ALL): array
    {
        return (new AstOptimizer($designSystem, $polyfills))->run($ast);
    }

    /**
     * @param list<Node> $ast
     * @param bool $track fill in the `dst` source locations of the nodes
     */
    public static function toCss(array $ast, bool $track = false): string
    {
        $pos = 0;
        $source = new Source(null, '');
        $css = '';

        foreach ($ast as $node) {
            self::stringify($node, 0, $track, $pos, $source, $css);
        }

        $source->code = $css;

        return $css;
    }

    /**
     * @param int $pos running output position (only maintained when tracking)
     */
    private static function stringify(Node $node, int $depth, bool $track, int &$pos, Source $source, string &$css): void
    {
        $indent = $depth === 0 ? '' : str_repeat('  ', $depth);

        // Declaration
        if ($node instanceof Declaration) {
            $value = $node->value ?? 'undefined';
            $css .= $indent . $node->property . ': ' . $value . ($node->important ? ' !important' : '') . ";\n";

            if ($track) {
                // indent
                $pos += strlen($indent);

                // node.property
                $start = $pos;
                $pos += strlen($node->property);

                // `: `
                $pos += 2;

                // node.value
                $pos += $node->value === null ? 0 : strlen($node->value);

                // !important
                if ($node->important) {
                    $pos += 11;
                }

                $end = $pos;

                // `;\n`
                $pos += 2;

                $node->dst = [$source, $start, $end];
            }
        }

        // Rule
        elseif ($node instanceof StyleRule) {
            $css .= $indent . $node->selector . " {\n";

            if ($track) {
                // indent
                $pos += strlen($indent);

                // node.selector
                $start = $pos;
                $pos += strlen($node->selector);

                // ` `
                $pos += 1;

                $end = $pos;
                $node->dst = [$source, $start, $end];

                // `{\n`
                $pos += 2;
            }

            foreach ($node->nodes as $child) {
                self::stringify($child, $depth + 1, $track, $pos, $source, $css);
            }

            $css .= $indent . "}\n";

            if ($track) {
                // indent
                $pos += strlen($indent);

                // `}\n`
                $pos += 2;
            }
        }

        // AtRule
        elseif ($node instanceof AtRule) {
            // Print at-rules without nodes with a `;` instead of an empty block.
            //
            // E.g.: `@layer base, components, utilities;`
            if ($node->nodes === []) {
                $css .= $indent . $node->name . ' ' . $node->params . ";\n";

                if ($track) {
                    // indent
                    $pos += strlen($indent);

                    // node.name
                    $start = $pos;
                    $pos += strlen($node->name);

                    // ` `
                    $pos += 1;

                    // node.params
                    $pos += strlen($node->params);
                    $end = $pos;

                    // `;\n`
                    $pos += 2;

                    $node->dst = [$source, $start, $end];
                }

                return;
            }

            $css .= $indent . $node->name . ($node->params !== '' ? ' ' . $node->params . ' ' : ' ') . "{\n";

            if ($track) {
                // indent
                $pos += strlen($indent);

                // node.name
                $start = $pos;
                $pos += strlen($node->name);

                if ($node->params !== '') {
                    // ` `
                    $pos += 1;

                    // node.params
                    $pos += strlen($node->params);
                }

                // ` `
                $pos += 1;

                $end = $pos;
                $node->dst = [$source, $start, $end];

                // `{\n`
                $pos += 2;
            }

            foreach ($node->nodes as $child) {
                self::stringify($child, $depth + 1, $track, $pos, $source, $css);
            }

            $css .= $indent . "}\n";

            if ($track) {
                // indent
                $pos += strlen($indent);

                // `}\n`
                $pos += 2;
            }
        }

        // Comment
        elseif ($node instanceof Comment) {
            $css .= $indent . '/*' . $node->value . "*/\n";

            if ($track) {
                // indent
                $pos += strlen($indent);

                // The comment itself. We do this instead of just the inside because it seems more useful to have the
                // entire comment span tracked.
                $start = $pos;
                $pos += 2 + strlen($node->value) + 2;
                $end = $pos;

                $node->dst = [$source, $start, $end];

                // `\n`
                $pos += 1;
            }
        }

        // These should've been handled already by `optimizeAst` which means we can safely ignore them here.
        // (`Context` and `AtRoot` print nothing.)
    }
}
