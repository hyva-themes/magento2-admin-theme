<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Ast;

final class Declaration extends Node
{
    public const KIND = 'declaration';

    /** @var string */
    public $property;
    /** @var string|null null = JavaScript `undefined` (the declaration is dropped when printing) */
    public $value;
    /** @var bool */
    public $important;

    public function __construct(string $property, ?string $value, bool $important = false)
    {
        $this->property = $property;
        $this->value = $value;
        $this->important = $important;
    }

    public function toArray(): array
    {
        $a = ['kind' => 'declaration', 'property' => $this->property, 'value' => $this->value, 'important' => $this->important];
        if ($this->src !== null) {
            $a['src'] = $this->src;
        }
        if ($this->dst !== null) {
            $a['dst'] = $this->dst;
        }
        return $a;
    }
}
