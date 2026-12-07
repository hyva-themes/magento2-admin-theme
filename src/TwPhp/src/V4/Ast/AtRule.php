<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Ast;

final class AtRule extends Node
{
    public const KIND = 'at-rule';

    /** @var string name including the leading `@` */
    public $name;
    /** @var string */
    public $params;
    /** @var list<Node> */
    public $nodes;

    /** @param list<Node> $nodes */
    public function __construct(string $name, string $params = '', array $nodes = [])
    {
        $this->name = $name;
        $this->params = $params;
        $this->nodes = $nodes;
    }

    public function toArray(): array
    {
        $a = ['kind' => 'at-rule', 'name' => $this->name, 'params' => $this->params, 'nodes' => Node::listToArray($this->nodes)];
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
