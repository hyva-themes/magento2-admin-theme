<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Utils;

/** Port of `utils/dimensions.ts`. */
final class Dimensions
{
    /** @var array<string,array{0:float,1:?string}|null> */
    private static $cache = [];

    /**
     * Parses a dimension such as `64rem` into `[64.0, 'rem']` (unit is null for unitless numbers), or null.
     *
     * @return array{0:float,1:?string}|null
     */
    public static function get(string $input): ?array
    {
        if (array_key_exists($input, self::$cache)) {
            return self::$cache[$input];
        }
        if (preg_match('/^(?<value>[-+]?(?:\d*\.)?\d+)(?<unit>[a-z]+|%)?$/iD', $input, $m) !== 1) {
            return self::$cache[$input] = null;
        }
        $value = (float) $m['value'];
        $unit = isset($m['unit']) && $m['unit'] !== '' ? $m['unit'] : null;

        return self::$cache[$input] = [$value, $unit];
    }
}
