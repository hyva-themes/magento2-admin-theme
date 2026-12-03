<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

/** Result of a walk callback (port of `WalkAction` in walk.ts). */
final class WalkAction
{
    public const CONTINUE = 0;
    public const SKIP = 1;
    public const STOP = 2;
    public const REPLACE = 3;
    public const REPLACE_SKIP = 4;
    public const REPLACE_STOP = 5;

    /** @var int */
    public $kind;
    /** @var list<mixed> */
    public $nodes;

    /** @var WalkAction|null */
    private static $continue;
    private static $skip;
    private static $stop;

    /** @param list<mixed> $nodes */
    private function __construct(int $kind, array $nodes = [])
    {
        $this->kind = $kind;
        $this->nodes = $nodes;
    }

    public static function continue(): self
    {
        return self::$continue ?? (self::$continue = new self(self::CONTINUE));
    }

    public static function skip(): self
    {
        return self::$skip ?? (self::$skip = new self(self::SKIP));
    }

    public static function stop(): self
    {
        return self::$stop ?? (self::$stop = new self(self::STOP));
    }

    /** @param mixed|list<mixed> $nodes a node or a list of nodes */
    public static function replace($nodes): self
    {
        return new self(self::REPLACE, self::wrap($nodes));
    }

    /** @param mixed|list<mixed> $nodes */
    public static function replaceSkip($nodes): self
    {
        return new self(self::REPLACE_SKIP, self::wrap($nodes));
    }

    /** @param mixed|list<mixed> $nodes */
    public static function replaceStop($nodes): self
    {
        return new self(self::REPLACE_STOP, self::wrap($nodes));
    }

    /**
     * @param mixed $nodes
     * @return list<mixed>
     */
    private static function wrap($nodes): array
    {
        return is_array($nodes) ? array_values($nodes) : [$nodes];
    }
}
