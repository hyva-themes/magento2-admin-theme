<?php

declare(strict_types=1);

namespace Hyva\TwPhp\Css;

final class AtRule extends Node
{
    public string $name;
    public string $params = '';
    /**
     * @var list<Node>|null
     */
    public ?array $nodes = null;
    /** Print `@name params {}` although the block is empty (an at-rule that `@apply` emptied: PostCSS keeps it). */
    public bool $keepEmpty = false;
    /** @param list<Node>|null $nodes null = statement at-rule without a block */
    public function __construct(string $name, string $params = '', ?array $nodes = null)
    {
        $this->name = $name;
        $this->params = $params;
        $this->nodes = $nodes;
    }

    public function __clone()
    {
        if ($this->nodes !== null) {
            foreach ($this->nodes as $i => $n) {
                $this->nodes[$i] = clone $n;
            }
        }
    }
}
