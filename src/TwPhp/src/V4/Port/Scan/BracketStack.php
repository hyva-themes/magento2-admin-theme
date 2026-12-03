<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Port\Scan;

/** Port of oxide's fixed size (32) bracket stack. */
final class BracketStack
{
    /** @var array<int,int> */
    private $stack = [];
    /** @var int */
    private $len = 0;

    public function isEmpty(): bool
    {
        return $this->len === 0;
    }

    public function push(int $bracket): bool
    {
        if ($this->len >= 32) {
            return false;
        }
        $this->stack[$this->len++] = $bracket === 40 ? 41 : ($bracket === 91 ? 93 : 125);

        return true;
    }

    public function pop(int $bracket): bool
    {
        if ($this->len === 0) {
            return false;
        }
        $this->len--;

        return $this->stack[$this->len] === $bracket;
    }

    public function reset(): void
    {
        $this->len = 0;
    }
}
