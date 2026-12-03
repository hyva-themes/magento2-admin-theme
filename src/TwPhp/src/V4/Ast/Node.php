<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Ast;

/**
 * A node of the Tailwind v4 AST (port of `ast.ts`). Nodes have identity: the engine keys sets/maps on them and mutates
 * them in place, exactly like the TypeScript objects.
 */
abstract class Node
{
    /** 'rule' | 'at-rule' | 'declaration' | 'comment' | 'context' | 'at-root' */
    public const KIND = '';

    /** @var array<mixed>|null source location in the input (`[sourceId, start, end]` style, see source maps) */
    public $src = null;
    /** @var array<mixed>|null source location in the output */
    public $dst = null;

    public function kind(): string
    {
        return static::KIND;
    }

    /** Plain-array form (what the JavaScript test harness sees). */
    abstract public function toArray(): array;

    /**
     * @param array<string,mixed> $a
     */
    public static function fromArray(array $a): Node
    {
        $kids = static function (array $a): array {
            return array_map([self::class, 'fromArray'], $a['nodes'] ?? []);
        };
        switch ($a['kind']) {
            case 'rule':
                $n = new StyleRule((string) $a['selector'], $kids($a));
                break;
            case 'at-rule':
                $n = new AtRule((string) $a['name'], (string) ($a['params'] ?? ''), $kids($a));
                break;
            case 'declaration':
                $n = new Declaration((string) $a['property'], array_key_exists('value', $a) && $a['value'] !== null ? (string) $a['value'] : null, !empty($a['important']));
                break;
            case 'comment':
                $n = new Comment((string) $a['value']);
                break;
            case 'context':
                $n = new Context((array) ($a['context'] ?? []), $kids($a));
                break;
            case 'at-root':
                $n = new AtRoot($kids($a));
                break;
            default:
                throw new \InvalidArgumentException('Unknown node kind: ' . $a['kind']);
        }
        if (isset($a['src'])) {
            $n->src = $a['src'];
        }
        if (isset($a['dst'])) {
            $n->dst = $a['dst'];
        }
        return $n;
    }

    /**
     * @param list<Node> $nodes
     * @return list<array<string,mixed>>
     */
    public static function listToArray(array $nodes): array
    {
        return array_map(static function (Node $n): array {
            return $n->toArray();
        }, $nodes);
    }

    /**
     * @param list<array<string,mixed>> $nodes
     * @return list<Node>
     */
    public static function listFromArray(array $nodes): array
    {
        return array_map([self::class, 'fromArray'], $nodes);
    }

    /** Deep copy (`cloneAstNode`). */
    public function __clone()
    {
        // children are cloned by the subclasses that have them
    }
}
