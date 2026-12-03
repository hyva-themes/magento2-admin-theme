<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

/**
 * Port of `walk.ts`: depth-first traversal with enter/exit hooks that may replace, skip or stop.
 * The hooks get `(Node $node, VisitContext $ctx)` and return null or a {@see WalkAction}.
 */
final class Walk
{
    /**
     * @param array<mixed> $ast list of nodes (objects with a `nodes` property, or arrays with a `nodes` key), modified in place
     * @param callable|array{enter?:callable,exit?:callable} $hooks
     */
    public static function walk(array &$ast, $hooks): void
    {
        if (is_callable($hooks)) {
            self::run($ast, $hooks, null);
        } else {
            self::run($ast, $hooks['enter'] ?? null, $hooks['exit'] ?? null);
        }
    }

    /**
     * @param array<mixed> $ast
     */
    private static function run(array &$ast, ?callable $enter, ?callable $exit): void
    {
        /** @var list<array{0:array<mixed>,1:int,2:object|null}> $stack frames hold references to the node lists */
        $stack = [];
        $stack[] = [&$ast, 0, null];
        $ctx = new VisitContext($stack);

        while ($stack !== []) {
            $depth = count($stack) - 1;
            $nodes = &$stack[$depth][0];
            $offset = $stack[$depth][1];
            $parent = $stack[$depth][2];

            if ($offset >= count($nodes)) {
                array_pop($stack);
                unset($nodes);
                continue;
            }
            // `~$offset` marks the exit phase of a node (two's complement like the original)
            $ctx->parent = $parent;
            $ctx->depth = $depth;

            if ($offset >= 0) {
                $ctx->index = $offset;
                // callbacks may take the node by reference (value-parser nodes are arrays that are mutated in place)
                $result = $enter === null ? null : $enter($nodes[$offset], $ctx);
                $kind = $result === null ? WalkAction::CONTINUE : $result->kind;

                switch ($kind) {
                    case WalkAction::CONTINUE:
                        if (is_array($nodes[$offset])) {
                            if (!empty($nodes[$offset]['nodes'])) {
                                $stack[] = [&$nodes[$offset]['nodes'], 0, &$nodes[$offset]];
                            }
                        } elseif (property_exists($nodes[$offset], 'nodes') && $nodes[$offset]->nodes !== []) {
                            $stack[] = [&$nodes[$offset]->nodes, 0, $nodes[$offset]];
                        }
                        $stack[$depth][1] = ~$offset;
                        unset($nodes);
                        continue 2;
                    case WalkAction::STOP:
                        return;
                    case WalkAction::SKIP:
                        $stack[$depth][1] = ~$offset;
                        unset($nodes);
                        continue 2;
                    case WalkAction::REPLACE:
                        array_splice($nodes, $offset, 1, $result->nodes);
                        unset($nodes);
                        continue 2;
                    case WalkAction::REPLACE_STOP:
                        array_splice($nodes, $offset, 1, $result->nodes);
                        return;
                    case WalkAction::REPLACE_SKIP:
                        array_splice($nodes, $offset, 1, $result->nodes);
                        $stack[$depth][1] += count($result->nodes);
                        unset($nodes);
                        continue 2;
                    default:
                        throw new \InvalidArgumentException('Invalid `WalkAction` in enter.');
                }
            }

            $index = ~$offset;
            $ctx->index = $index;
            $result = $exit === null ? null : $exit($nodes[$index], $ctx);
            $kind = $result === null ? WalkAction::CONTINUE : $result->kind;

            switch ($kind) {
                case WalkAction::CONTINUE:
                    $stack[$depth][1] = $index + 1;
                    unset($nodes);
                    continue 2;
                case WalkAction::STOP:
                    return;
                case WalkAction::REPLACE:
                    array_splice($nodes, $index, 1, $result->nodes);
                    $stack[$depth][1] = $index + count($result->nodes);
                    unset($nodes);
                    continue 2;
                case WalkAction::REPLACE_STOP:
                    array_splice($nodes, $index, 1, $result->nodes);
                    return;
                case WalkAction::REPLACE_SKIP:
                    array_splice($nodes, $index, 1, $result->nodes);
                    $stack[$depth][1] = $index + count($result->nodes);
                    unset($nodes);
                    continue 2;
                default:
                    throw new \InvalidArgumentException('Invalid `WalkAction` in exit.');
            }
        }
    }
}
