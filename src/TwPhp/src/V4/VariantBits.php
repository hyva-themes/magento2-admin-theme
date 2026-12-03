<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

/**
 * Arbitrary-width bit set standing in for the JavaScript BigInt that compile.ts uses to record which variants a rule
 * uses (`1n << index`). Words are 30 bits wide, least significant first.
 */
final class VariantBits
{
    private const W = 30;

    /** @var list<int> */
    private $words = [];

    public function add(int $bit): void
    {
        $w = intdiv($bit, self::W);
        while (count($this->words) <= $w) {
            $this->words[] = 0;
        }
        $this->words[$w] |= 1 << ($bit % self::W);
    }

    /** @return int negative / 0 / positive like `a - z` of two BigInts */
    public function compare(VariantBits $z): int
    {
        $n = max(count($this->words), count($z->words));
        for ($i = $n - 1; $i >= 0; $i--) {
            $a = $this->words[$i] ?? 0;
            $b = $z->words[$i] ?? 0;
            if ($a !== $b) {
                return $a <=> $b;
            }
        }
        return 0;
    }
}
