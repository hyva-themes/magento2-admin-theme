<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Rpc;

use Hyva\TwPhp\V4\Ast\Node;
use Hyva\TwPhp\V4\CssParser as Parser;

/** JSON adapter of `css-parser.ts` for the test harness (AST nodes travel as plain arrays). */
final class CssParser
{
    /**
     * @param array<string,mixed>|null $opts
     * @return list<array<string,mixed>>
     */
    public static function parse(string $input, ?array $opts = null): array
    {
        $from = isset($opts['from']) && is_string($opts['from']) ? $opts['from'] : null;

        // a `CssSyntaxError` travels with its class name (the TypeScript throws `CssSyntaxError` since 4.3)
        return Node::listToArray(Parser::parse($input, $from));
    }

    /**
     * @param list<array<string,mixed>>|null $nodes
     * @return array<string,mixed>
     */
    public static function parseAtRule(string $buffer, ?array $nodes = null): array
    {
        return Parser::parseAtRule($buffer, Node::listFromArray($nodes ?? []))->toArray();
    }
}
