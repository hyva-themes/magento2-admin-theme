<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

/**
 * A parsed candidate (candidate.ts `Candidate`):
 *  - arbitrary:  `[color:red]/50!`   => property, value, modifier
 *  - static:     `underline`         => root
 *  - functional: `bg-red-500`        => root, value (UtilityValue|null), modifier
 * Every kind also has variants, important and raw.
 */
final class Candidate
{
    /** @var string 'arbitrary' | 'static' | 'functional' */
    public $kind;
    /** @var string|null static and functional */
    public $root = null;
    /** @var string|null arbitrary */
    public $property = null;
    /** @var string|UtilityValue|null arbitrary: the CSS value (string); functional: UtilityValue or null (like `candidate.value` in TS) */
    public $value = null;
    /** @var CandidateModifier|null arbitrary and functional */
    public $modifier = null;
    /** @var list<Variant> */
    public $variants = [];
    /** @var bool */
    public $important = false;
    /** @var string */
    public $raw = '';

    public function __construct(string $kind)
    {
        $this->kind = $kind;
    }

    public function toArray(): array
    {
        $variants = array_map(static function (Variant $v): array {
            return $v->toArray();
        }, $this->variants);
        $mod = $this->modifier === null ? null : $this->modifier->toArray();
        switch ($this->kind) {
            case 'arbitrary':
                return ['kind' => 'arbitrary', 'property' => $this->property, 'value' => $this->value, 'modifier' => $mod, 'variants' => $variants, 'important' => $this->important, 'raw' => $this->raw];
            case 'static':
                return ['kind' => 'static', 'root' => $this->root, 'variants' => $variants, 'important' => $this->important, 'raw' => $this->raw];
            default:
                return [
                    'kind' => 'functional',
                    'root' => $this->root,
                    'value' => $this->value === null ? null : $this->value->toArray(),
                    'modifier' => $mod,
                    'variants' => $variants,
                    'important' => $this->important,
                    'raw' => $this->raw,
                ];
        }
    }

    public function __clone()
    {
        if (is_object($this->value)) {
            $this->value = clone $this->value;
        }
        if ($this->modifier !== null) {
            $this->modifier = clone $this->modifier;
        }
        foreach ($this->variants as $i => $v) {
            $this->variants[$i] = clone $v;
        }
    }
}
