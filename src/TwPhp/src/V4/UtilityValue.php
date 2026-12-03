<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

/**
 * The value part of a functional candidate or variant:
 *  - `named`:     `bg-red-500` => value `red-500`, `w-1/2` => value `1`, fraction `1/2` (candidates only)
 *  - `arbitrary`: `bg-[#0088cc]` / `bg-(color:--x)` => value, dataType (dataType only on candidates)
 * Mirrors NamedUtilityValue / ArbitraryUtilityValue / Named|ArbitraryVariantValue of candidate.ts.
 */
final class UtilityValue
{
    /** @var string 'named' | 'arbitrary' */
    public $kind;
    /** @var string */
    public $value;
    /** @var string|null named candidate values only */
    public $fraction = null;
    /** @var string|null arbitrary candidate values only */
    public $dataType = null;
    /** @var bool whether this value belongs to a candidate (adds `fraction` / `dataType` keys to the array form) */
    public $forCandidate = true;

    public function __construct(string $kind, string $value, ?string $fraction = null, ?string $dataType = null, bool $forCandidate = true)
    {
        $this->kind = $kind;
        $this->value = $value;
        $this->fraction = $fraction;
        $this->dataType = $dataType;
        $this->forCandidate = $forCandidate;
    }

    public static function named(string $value, ?string $fraction = null): self
    {
        return new self('named', $value, $fraction, null, true);
    }

    public static function arbitrary(string $value, ?string $dataType = null): self
    {
        return new self('arbitrary', $value, null, $dataType, true);
    }

    public static function variantNamed(string $value): self
    {
        return new self('named', $value, null, null, false);
    }

    public static function variantArbitrary(string $value): self
    {
        return new self('arbitrary', $value, null, null, false);
    }

    public function toArray(): array
    {
        if (!$this->forCandidate) {
            return ['kind' => $this->kind, 'value' => $this->value];
        }
        if ($this->kind === 'named') {
            return ['kind' => 'named', 'value' => $this->value, 'fraction' => $this->fraction];
        }
        return ['kind' => 'arbitrary', 'dataType' => $this->dataType, 'value' => $this->value];
    }
}
