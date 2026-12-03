<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

/** `bg-red-500/50` (named) or `bg-red-500/[50%]` (arbitrary). */
final class CandidateModifier
{
    /** @var string 'named' | 'arbitrary' */
    public $kind;
    /** @var string */
    public $value;

    public function __construct(string $kind, string $value)
    {
        $this->kind = $kind;
        $this->value = $value;
    }

    public function toArray(): array
    {
        return ['kind' => $this->kind, 'value' => $this->value];
    }
}
