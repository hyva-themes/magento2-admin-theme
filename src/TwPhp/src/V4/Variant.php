<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

/**
 * A parsed variant (candidate.ts `Variant`):
 *  - arbitrary:  `[&_p]`            => selector, relative
 *  - static:     `hover`            => root
 *  - functional: `aria-disabled`    => root, value (UtilityValue of a variant|null), modifier
 *  - compound:   `group-hover`      => root, modifier, variant (the wrapped Variant)
 */
final class Variant
{
    /** @var string 'arbitrary' | 'static' | 'functional' | 'compound' */
    public $kind;
    /** @var string|null static, functional and compound */
    public $root = null;
    /** @var string|null arbitrary */
    public $selector = null;
    /** @var bool arbitrary */
    public $relative = false;
    /** @var UtilityValue|null functional */
    public $value = null;
    /** @var CandidateModifier|null functional and compound */
    public $modifier = null;
    /** @var Variant|null compound */
    public $variant = null;

    public function __construct(string $kind)
    {
        $this->kind = $kind;
    }

    public static function arbitrary(string $selector, bool $relative): self
    {
        $v = new self('arbitrary');
        $v->selector = $selector;
        $v->relative = $relative;
        return $v;
    }

    public static function static(string $root): self
    {
        $v = new self('static');
        $v->root = $root;
        return $v;
    }

    public static function functional(string $root, ?UtilityValue $value, ?CandidateModifier $modifier): self
    {
        $v = new self('functional');
        $v->root = $root;
        $v->value = $value;
        $v->modifier = $modifier;
        return $v;
    }

    public static function compound(string $root, ?CandidateModifier $modifier, Variant $variant): self
    {
        $v = new self('compound');
        $v->root = $root;
        $v->modifier = $modifier;
        $v->variant = $variant;
        return $v;
    }

    public function toArray(): array
    {
        switch ($this->kind) {
            case 'arbitrary':
                return ['kind' => 'arbitrary', 'selector' => $this->selector, 'relative' => $this->relative];
            case 'static':
                return ['kind' => 'static', 'root' => $this->root];
            case 'functional':
                return [
                    'kind' => 'functional',
                    'root' => $this->root,
                    'value' => $this->value === null ? null : $this->value->toArray(),
                    'modifier' => $this->modifier === null ? null : $this->modifier->toArray(),
                ];
            default:
                return [
                    'kind' => 'compound',
                    'root' => $this->root,
                    'modifier' => $this->modifier === null ? null : $this->modifier->toArray(),
                    'variant' => $this->variant->toArray(),
                ];
        }
    }

    public function __clone()
    {
        if ($this->value !== null) {
            $this->value = clone $this->value;
        }
        if ($this->modifier !== null) {
            $this->modifier = clone $this->modifier;
        }
        if ($this->variant !== null) {
            $this->variant = clone $this->variant;
        }
    }
}
