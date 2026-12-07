<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Ast;

final class Comment extends Node
{
    public const KIND = 'comment';

    /** @var string */
    public $value;

    public function __construct(string $value)
    {
        $this->value = $value;
    }

    public function toArray(): array
    {
        $a = ['kind' => 'comment', 'value' => $this->value];
        if ($this->src !== null) {
            $a['src'] = $this->src;
        }
        if ($this->dst !== null) {
            $a['dst'] = $this->dst;
        }
        return $a;
    }
}
