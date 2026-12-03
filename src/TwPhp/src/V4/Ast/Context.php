<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Ast;

final class Context extends Node
{
    public const KIND = 'context';

    /** @var array<string,string|bool> */
    public $context;
    /** @var list<Node> */
    public $nodes;

    /**
     * @param array<string,string|bool> $context
     * @param list<Node> $nodes
     */
    public function __construct(array $context, array $nodes = [])
    {
        $this->context = $context;
        $this->nodes = $nodes;
    }

    public function toArray(): array
    {
        return ['kind' => 'context', 'context' => (object) $this->context, 'nodes' => Node::listToArray($this->nodes)];
    }

    public function __clone()
    {
        foreach ($this->nodes as $i => $n) {
            $this->nodes[$i] = clone $n;
        }
    }
}
