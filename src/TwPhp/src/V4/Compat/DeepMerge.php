<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Compat;

/** Port of `compat/config/deep-merge.ts`. See {@see Js} for the object model. */
final class DeepMerge
{
    /** Port of `isPlainObject` */
    public static function isPlainObject($value): bool
    {
        return Js::isPlainObject($value);
    }

    /**
     * `deepMerge(target, sources, customizer, path)`. PHP arrays are values, so the merged object is returned (the TS
     * mutates and returns `target`). The customizer `(mixed $a, mixed $b, array $keypath): mixed` returns `null`
     * where the TS returns `undefined` (fall back to the default behavior).
     *
     * @param array<int|string,mixed> $target
     * @param list<array<int|string,mixed>|null> $sources
     * @param array<int,int|string> $path
     * @return array<int|string,mixed>
     */
    public static function deepMerge(array $target, array $sources, callable $customizer, array $path = []): array
    {
        foreach ($sources as $source) {
            if ($source === null) {
                continue;
            }

            foreach ($source as $k => $sourceValue) {
                $path[] = $k;
                $targetValue = $target[$k] ?? null;
                $merged = $customizer($targetValue, $sourceValue, $path);

                if ($merged !== null) {
                    $target[$k] = $merged;
                } elseif (!Js::isPlainObject($targetValue) || !Js::isPlainObject($sourceValue)) {
                    $target[$k] = $sourceValue;
                } else {
                    $target[$k] = self::deepMerge([], [$targetValue, $sourceValue], $customizer, $path);
                }
                array_pop($path);
            }
        }

        return Js::normalize($target);
    }
}
