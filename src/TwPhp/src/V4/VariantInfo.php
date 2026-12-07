<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

/** A registered variant: `{ kind, order, applyFn, compoundsWith, compounds }` in variants.ts. */
final class VariantInfo
{
    /** @var string 'static' | 'functional' | 'compound' */
    public $kind;
    /** @var int */
    public $order;
    /** @var callable (Node $rule, Variant $variant): ?false  — `false` = JavaScript `null` (cannot apply), anything else = applied */
    public $applyFn;
    /** @var int Compounds flags: the rules a compound variant accepts */
    public $compoundsWith;
    /** @var int Compounds flags: the rules this variant generates */
    public $compounds;

    public function __construct(string $kind, int $order, callable $applyFn, int $compoundsWith, int $compounds)
    {
        $this->kind = $kind;
        $this->order = $order;
        $this->applyFn = $applyFn;
        $this->compoundsWith = $compoundsWith;
        $this->compounds = $compounds;
    }
}
