<?php

declare(strict_types=1);

namespace Hyva\TwPhp\Util;

/** Tiny opt-in profiler (call `Prof::enable()`); costs one boolean check when disabled. */
final class Prof
{
    public static bool $on = false;
    /** @var array<string,array{0:float,1:int}> */
    public static array $data = [];
    /** @var array<string,int> */
    private static array $open = [];

    public static function enable(): void
    {
        self::$on = true;
        self::$data = [];
    }

    public static function start(string $k): void
    {
        self::$open[$k] = hrtime(true);
    }

    public static function end(string $k): void
    {
        $d = (hrtime(true) - (self::$open[$k] ?? hrtime(true))) / 1e6;
        self::$data[$k] ??= [0.0, 0];
        self::$data[$k][0] += $d;
        self::$data[$k][1]++;
    }

    public static function report(): string
    {
        uasort(self::$data, static fn($a, $b) => $b[0] <=> $a[0]);
        $out = '';
        foreach (self::$data as $k => [$ms, $n]) {
            $out .= sprintf("  %-28s %8.1f ms  %9d calls\n", $k, $ms, $n);
        }
        return $out;
    }
}
