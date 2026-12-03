<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Ast;

final class AtRoot extends Node
{
    public const KIND = 'at-root';

    /** @var list<Node> */
    public $nodes;

    /** @param list<Node> $nodes */
    public function __construct(array $nodes = [])
    {
        $this->nodes = $nodes;
    }

    public function toArray(): array
    {
        return ['kind' => 'at-root', 'nodes' => Node::listToArray($this->nodes)];
    }

    public function __clone()
    {
        foreach ($this->nodes as $i => $n) {
            $this->nodes[$i] = clone $n;
        }
    }
}
