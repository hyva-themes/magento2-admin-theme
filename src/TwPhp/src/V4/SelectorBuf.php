<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

/**
 * Mutable node used while {@see SelectorParser::parse()} builds the selector AST (the TS parser mutates node lists in
 * place and switches the list it appends to); the result is converted to plain arrays by {@see self::listToArray()}.
 *
 * @internal
 */
final class SelectorBuf
{
    /** @var string */
    public $kind;
    /** @var string|null */
    public $value;
    /** @var list<SelectorBuf> */
    public $nodes = [];

    public function __construct(string $kind, ?string $value = null)
    {
        $this->kind = $kind;
        $this->value = $value;
    }

    /** @param array<string,mixed> $node */
    public static function fromArray(array $node): self
    {
        $b = new self($node['kind'], $node['value'] ?? null);
        if (isset($node['nodes'])) {
            foreach ($node['nodes'] as $child) {
                $b->nodes[] = self::fromArray($child);
            }
        }

        return $b;
    }

    /**
     * @param list<SelectorBuf> $nodes
     * @return list<array<string,mixed>>
     */
    public static function listToArray(array $nodes): array
    {
        $out = [];
        foreach ($nodes as $n) {
            $out[] = $n->toArray();
        }

        return $out;
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        switch ($this->kind) {
            case 'selector':
            case 'value':
            case 'combinator':
                return ['kind' => $this->kind, 'value' => (string) $this->value];
            case 'function':
                return ['kind' => 'function', 'value' => (string) $this->value, 'nodes' => self::listToArray($this->nodes)];
            default: // complex, compound, list
                return ['kind' => $this->kind, 'nodes' => self::listToArray($this->nodes)];
        }
    }
}
