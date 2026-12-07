<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Css;

final class SelNode
{
    /** @var string tag|class|id|attr|pseudo|comb|univ|nest */
    public string $type;
    public string $raw;
    /** unescaped name for classes/ids, the symbol for combinators (` ` for descendant), the text otherwise */
    public string $value;
    /** @var list<SelSelector>|null arguments of a functional pseudo */
    public ?array $args = null;
    /** Whitespace that stood in front of this node (the blank after a comma travels with the node, like in postcss-selector-parser). */
    public string $before = '';

    public function __construct(string $type, string $raw, string $value)
    {
        $this->type = $type;
        $this->raw = $raw;
        $this->value = $value;
    }

    public function __clone()
    {
        if ($this->args !== null) {
            foreach ($this->args as $i => $a) {
                $this->args[$i] = clone $a;
            }
        }
    }

    public function toString(): string
    {
        if ($this->before !== '') {
            return $this->before . $this->bare();
        }
        return $this->bare();
    }

    private function bare(): string
    {
        if ($this->type === 'pseudo' && $this->args !== null) {
            return $this->raw . '(' . Selector::stringify($this->args) . ')';
        }
        return $this->raw;
    }
}
