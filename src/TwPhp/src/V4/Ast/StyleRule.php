<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Ast;

final class StyleRule extends Node
{
    public const KIND = 'rule';

    /** @var string */
    public $selector;
    /** @var list<Node> */
    public $nodes;

    /** @param list<Node> $nodes */
    public function __construct(string $selector, array $nodes = [])
    {
        $this->selector = $selector;
        $this->nodes = $nodes;
    }

    public function toArray(): array
    {
        $a = ['kind' => 'rule', 'selector' => $this->selector, 'nodes' => Node::listToArray($this->nodes)];
        if ($this->src !== null) {
            $a['src'] = $this->src;
        }
        if ($this->dst !== null) {
            $a['dst'] = $this->dst;
        }
        return $a;
    }

    public function __clone()
    {
        foreach ($this->nodes as $i => $n) {
            $this->nodes[$i] = clone $n;
        }
    }
}
