<?php

declare(strict_types=1);

namespace Hyva\TwPhp\Util;

use InvalidArgumentException;

/** Port of Tailwind's toPath(): `a[0].b` => ['a', '0', 'b'] (dots inside brackets are kept). */
final class Path
{
    /**
     * @param string|list<string> $path
     * @return list<string>
     */
    public static function toPath($path): array
    {
        if (is_array($path)) {
            return $path;
        }
        if (substr_count($path, '[') !== substr_count($path, ']')) {
            throw new InvalidArgumentException("Path is invalid. Has unbalanced brackets: $path");
        }
        return array_values(array_filter(preg_split('/\.(?![^\[]*\])|[\[\]]/', $path), static fn($s) => $s !== ''));
    }
}
