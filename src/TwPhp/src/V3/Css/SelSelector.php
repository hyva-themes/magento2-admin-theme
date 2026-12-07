<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Css;

final class SelSelector
{
    /** @var list<SelNode> */
    public array $nodes = [];
    public string $before = '';
    public string $after = '';

    public function __clone()
    {
        foreach ($this->nodes as $i => $n) {
            $this->nodes[$i] = clone $n;
        }
    }

    public function toString(): string
    {
        $s = $this->before;
        foreach ($this->nodes as $n) {
            $s .= $n->toString();
        }
        return $s . $this->after;
    }
}
