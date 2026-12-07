<?php

declare(strict_types=1);

namespace Hyva\TwPhp\Css;

final class Decl extends Node
{
    public string $prop;
    public string $value;
    public bool $important = false;
    public function __construct(string $prop, string $value, bool $important = false)
    {
        $this->prop = $prop;
        $this->value = $value;
        $this->important = $important;
    }
}
