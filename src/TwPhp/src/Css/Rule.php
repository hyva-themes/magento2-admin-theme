<?php

declare(strict_types=1);

namespace Hyva\TwPhp\Css;

final class Rule extends Node
{
    public string $selector;
    /**
     * @var list<Node>
     */
    public array $nodes = [];
    /** @param list<Node> $nodes */
    public function __construct(string $selector, array $nodes = [])
    {
        $this->selector = $selector;
        $this->nodes = $nodes;
    }

    public function __clone()
    {
        foreach ($this->nodes as $i => $n) {
            $this->nodes[$i] = clone $n;
        }
    }
}
