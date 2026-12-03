<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

/** What walk hooks learn about the position of the node being visited. */
final class VisitContext
{
    /** @var object|null */
    public $parent = null;
    /** @var int */
    public $depth = 0;
    /** @var int position of the node in its parent's list (`ctx.index`; in the exit phase the original position) */
    public $index = 0;
    /** @var array<mixed> the walker's frame stack (by reference) */
    private $stack;

    /** @param array<mixed> $stack */
    public function __construct(array &$stack)
    {
        $this->stack = &$stack;
    }

    /**
     * `ctx.siblings`: the list the current node lives in (computed on demand: handing out the list on every step would
     * force a copy of it each time a hook replaces a node).
     *
     * @return array<mixed>
     */
    public function siblings(): array
    {
        return $this->stack[count($this->stack) - 1][0];
    }

    /** @return list<object> the ancestors, outermost first */
    public function path(): array
    {
        $path = [];
        for ($i = 1, $n = count($this->stack); $i < $n; $i++) {
            if ($this->stack[$i][2] !== null) {
                $path[] = $this->stack[$i][2];
            }
        }
        return $path;
    }
}
