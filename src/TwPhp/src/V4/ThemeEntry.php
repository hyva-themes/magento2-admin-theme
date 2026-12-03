<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

/** One theme variable: `{ value, options, src }` in theme.ts (mutated in place, e.g. to mark it used). */
final class ThemeEntry
{
    /** @var string */
    public $value;
    /** @var int */
    public $options;
    /** @var array<mixed>|null */
    public $src;

    /** @param array<mixed>|null $src */
    public function __construct(string $value, int $options = 0, ?array $src = null)
    {
        $this->value = $value;
        $this->options = $options;
        $this->src = $src;
    }
}
