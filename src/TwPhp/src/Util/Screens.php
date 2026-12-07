<?php

declare(strict_types=1);

namespace Hyva\TwPhp\Util;

final class Screens
{
    /**
     * Normalise the `screens` theme value (port of Tailwind's normalizeScreens + buildMediaQuery).
     *
     * `values` is the list of {min, max, raw} entries of a screen; `min` is the first min-width
     * and `mins` every min-width of the screen.
     *
     * @return list<array{name:string,query:string,min:?string,mins:list<string>,values:list<array{min?:string,max?:string,raw?:string}>}>
     * @param mixed $screens
     */
    public static function normalize($screens): array
    {
        $out = [];
        foreach ((array)$screens as $name => $v) {
            $name = (string)$name;
            $items = is_array($v) && array_is_list($v) ? $v : [$v];
            $values = [];
            foreach ($items as $item) {
                if (is_string($item)) {
                    // inside a list a bare string is not a screen value in Tailwind: it contributes nothing
                    $values[] = is_array($v) && array_is_list($v) ? [] : ['min' => $item];
                } elseif (is_array($item)) {
                    $val = [];
                    $min = $item['min'] ?? $item['min-width'] ?? null;
                    if ($min !== null) {
                        $val['min'] = (string)$min;
                    }
                    if (isset($item['max'])) {
                        $val['max'] = (string)$item['max'];
                    }
                    if (isset($item['raw'])) {
                        $val['raw'] = (string)$item['raw'];
                    }
                    $values[] = $val;
                }
            }
            $queries = [];
            $mins = [];
            foreach ($values as $val) {
                if (isset($val['raw'])) {
                    $queries[] = $val['raw'];
                    continue;
                }
                $q = [];
                if (isset($val['min']) && $val['min'] !== '') {
                    $q[] = '(min-width: ' . $val['min'] . ')';
                    $mins[] = $val['min'];
                }
                if (isset($val['max']) && $val['max'] !== '') {
                    $q[] = '(max-width: ' . $val['max'] . ')';
                }
                $queries[] = implode(' and ', $q);
            }
            $out[] = [
                'name' => $name,
                // Tailwind joins the values of one screen with `,` (a nested array's toString)
                'query' => implode(',', $queries),
                'min' => $mins[0] ?? null,
                'mins' => $mins,
                'values' => $values,
            ];
        }
        return $out;
    }

    /** Approximate pixel size for ordering of dynamic min-/max- variants. */
    public static function px(string $v): float
    {
        if (preg_match('/^\s*(-?[\d.]+)\s*(px|rem|em)?/', $v, $m)) {
            $n = (float)$m[1];
            return ($m[2] ?? 'px') === 'px' ? $n : $n * 16;
        }
        return 0.0;
    }

    /**
     * Port of Tailwind's normalizeScreens() (the exact shape: name, not, values of min/max/raw).
     *
     * @param mixed $screens
     * @return list<array{name:string,not:bool,values:list<array{min:?string,max:?string,raw:?string}>}>
     */
    public static function normalizeTw($screens, bool $root = true): array
    {
        $entries = [];
        if (is_array($screens) && $screens !== [] && array_is_list($screens)) {
            foreach ($screens as $screen) {
                if ($root && is_array($screen) && array_is_list($screen)) {
                    throw new \InvalidArgumentException('The tuple syntax is not supported for `screens`.');
                }
                if (is_string($screen)) {
                    $entries[] = [$screen, $screen, true];
                } else {
                    $entries[] = [(string)$screen[0], $screen[1] ?? null, false];
                }
            }
        } else {
            foreach ((array)$screens as $name => $options) {
                $entries[] = [(string)$name, $options, false];
            }
        }
        $resolve = static function ($o): array {
            $o = (array)$o;
            return ['min' => isset($o['min']) ? (string)$o['min'] : (isset($o['min-width']) ? (string)$o['min-width'] : null), 'max' => isset($o['max']) ? (string)$o['max'] : null, 'raw' => isset($o['raw']) ? (string)$o['raw'] : null];
        };
        $out = [];
        foreach ($entries as [$name, $options, $isString]) {
            if ($isString) {
                $out[] = ['name' => $name, 'not' => false, 'values' => [['min' => $name, 'max' => null, 'raw' => null]]];
            } elseif (is_string($options)) {
                $out[] = ['name' => $name, 'not' => false, 'values' => [['min' => $options, 'max' => null, 'raw' => null]]];
            } elseif (is_array($options) && $options !== [] && array_is_list($options)) {
                $out[] = ['name' => $name, 'not' => false, 'values' => array_map($resolve, $options)];
            } else {
                $out[] = ['name' => $name, 'not' => false, 'values' => [$resolve($options)]];
            }
        }
        return $out;
    }
}
