<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

/**
 * Port of the `Utilities` class in utilities.ts: the registry of utilities by root name.
 * A suggestion group is `['supportsNegative' => bool|null, 'values' => list<string|null>, 'modifiers' => list<string>]`.
 */
final class Utilities
{
    /** @var array<string,list<Utility>> */
    private $utilities = [];
    /** @var array<string,callable> */
    private $completions = [];

    public function static(string $name, callable $compileFn): void
    {
        $this->utilities[$name][] = new Utility('static', $compileFn);
    }

    /** @param array{types:list<string>}|null $options */
    public function functional(string $name, callable $compileFn, ?array $options = null): void
    {
        $this->utilities[$name][] = new Utility('functional', $compileFn, $options);
    }

    public function has(string $name, string $kind): bool
    {
        if (!isset($this->utilities[$name])) {
            return false;
        }
        foreach ($this->utilities[$name] as $fn) {
            if ($fn->kind === $kind) {
                return true;
            }
        }
        return false;
    }

    /** @return list<Utility> */
    public function get(string $name): array
    {
        return $this->utilities[$name] ?? [];
    }

    /** @return list<array<string,mixed>> */
    public function getCompletions(string $name): array
    {
        if ($this->has($name, 'static')) {
            return isset($this->completions[$name])
                ? ($this->completions[$name])()
                : [['supportsNegative' => false, 'values' => [], 'modifiers' => []]];
        }
        return isset($this->completions[$name]) ? ($this->completions[$name])() : [];
    }

    public function suggest(string $name, callable $groups): void
    {
        $existing = $this->completions[$name] ?? null;
        if ($existing !== null) {
            $this->completions[$name] = static function () use ($existing, $groups): array {
                return array_merge($existing(), $groups());
            };
        } else {
            $this->completions[$name] = $groups;
        }
    }

    /** @return list<string> */
    public function keys(string $kind): array
    {
        $keys = [];
        foreach ($this->utilities as $key => $fns) {
            foreach ($fns as $fn) {
                if ($fn->kind === $kind) {
                    $keys[] = (string) $key;
                    break;
                }
            }
        }
        return $keys;
    }
}
