<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Rpc;

use Hyva\TwPhp\V4\AstUtil as Ast;
use Hyva\TwPhp\V4\Ast\Node;
use Hyva\TwPhp\V4\DesignSystem;
use Hyva\TwPhp\V4\Polyfills;
use Hyva\TwPhp\V4\Theme;

/** JSON adapter of `ast.ts` for the test harness (AST nodes travel as plain arrays). */
final class AstUtil
{
    /**
     * @param list<array<string,mixed>>|null $nodes
     * @return array<string,mixed>
     */
    public static function styleRule(string $selector, ?array $nodes = null): array
    {
        return Ast::styleRule($selector, Node::listFromArray($nodes ?? []))->toArray();
    }

    /**
     * @param list<array<string,mixed>>|null $nodes
     * @return array<string,mixed>
     */
    public static function atRule(string $name, ?string $params = null, ?array $nodes = null): array
    {
        return Ast::atRule($name, $params ?? '', Node::listFromArray($nodes ?? []))->toArray();
    }

    /**
     * @param list<array<string,mixed>>|null $nodes
     * @return array<string,mixed>
     */
    public static function rule(string $selector, ?array $nodes = null): array
    {
        return Ast::rule($selector, Node::listFromArray($nodes ?? []))->toArray();
    }

    /** @return array<string,mixed> */
    public static function decl(string $property, ?string $value, ?bool $important = null): array
    {
        return Ast::decl($property, $value, $important ?? false)->toArray();
    }

    /** @return array<string,mixed> */
    public static function comment(string $value): array
    {
        return Ast::comment($value)->toArray();
    }

    /**
     * @param array<string,string|bool> $context
     * @param list<array<string,mixed>> $nodes
     * @return array<string,mixed>
     */
    public static function context(array $context, array $nodes): array
    {
        return Ast::context($context, Node::listFromArray($nodes))->toArray();
    }

    /**
     * @param list<array<string,mixed>> $nodes
     * @return array<string,mixed>
     */
    public static function atRoot(array $nodes): array
    {
        return Ast::atRoot(Node::listFromArray($nodes))->toArray();
    }

    /**
     * @param array<string,mixed> $node
     * @return array<string,mixed>
     */
    public static function cloneAstNode(array $node): array
    {
        return Ast::cloneAstNode(Node::fromArray($node))->toArray();
    }

    /**
     * The design system cannot cross the JSON boundary: a fresh one over an empty theme is used.
     *
     * @param list<array<string,mixed>> $ast
     * @param mixed $designSystem ignored
     * @return list<array<string,mixed>>
     */
    public static function optimizeAst(array $ast, $designSystem = null, ?int $polyfills = null): array
    {
        return Node::listToArray(Ast::optimizeAst(
            Node::listFromArray($ast),
            new DesignSystem(new Theme()),
            $polyfills ?? Polyfills::ALL
        ));
    }

    /**
     * @param list<array<string,mixed>> $ast
     * @return list<array<string,mixed>>
     */
    public static function handleNesting(array $ast): array
    {
        return Node::listToArray(Ast::handleNesting(Node::listFromArray($ast)));
    }

    /** @param list<array<string,mixed>> $ast */
    public static function toCss(array $ast, ?bool $track = null): string
    {
        return Ast::toCss(Node::listFromArray($ast), $track ?? false);
    }
}
