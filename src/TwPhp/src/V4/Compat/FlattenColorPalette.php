<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Compat;

use Hyva\TwPhp\V4\ThemeOptions;

/** Port of `compat/flatten-color-palette.ts`. */
final class FlattenColorPalette
{
    /**
     * @param array<int|string,mixed>|null $colors
     * @return array<string,string>
     */
    public static function flattenColorPalette(?array $colors): array
    {
        $result = [];
        $colors = $colors ?? [];

        foreach ($colors as $root => $children) {
            $root = (string) $root;
            if ($root === '__CSS_VALUES__') {
                continue;
            }
            if (is_array($children)) {
                foreach (self::flattenColorPalette($children) as $parent => $value) {
                    $parent = (string) $parent;
                    $result[$root . ($parent === 'DEFAULT' ? '' : '-' . $parent)] = $value;
                }
            } else {
                $result[$root] = $children;
            }
        }

        if (array_key_exists('__CSS_VALUES__', $colors)) {
            foreach ($colors['__CSS_VALUES__'] ?? [] as $key => $value) {
                if (((int) $value & ThemeOptions::DEFAULT) === 0) {
                    $result[$key] = $colors[$key] ?? null;
                }
            }
        }

        return Js::normalize($result);
    }
}
