<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Plugin;

use Closure;
use Hyva\TwPhp\V3\Config;
use Hyva\TwPhp\Css\AtRule;
use Hyva\TwPhp\Css\Decl;
use Hyva\TwPhp\Css\Rule;
use Hyva\TwPhp\V3\Engine\Registry;
use Hyva\TwPhp\V3\Theme\Theme;
use Hyva\TwPhp\Util\Screens;
use Hyva\TwPhp\Util\SelectorPrefix;
use Hyva\TwPhp\Util\Str;

/**
 * Tailwind v3.4 built-in variants. Registration order is the order of variant rules in the output:
 *
 *   before:  child, pseudo-elements, pseudo-classes (+group/peer), has, aria, data
 *   (user plugins)
 *   after:   supports, motion, contrast, [dark when darkMode is "class"], screens, orientation,
 *            direction, dark, forced-colors, print
 */
final class CoreVariants
{
    /** Tailwind's removeAlphaVariables(): drop opacity custom properties, e.g. for `:visited`. */
    private static function removeAlpha(array $vars): Closure
    {
        return static function (array $nodes) use ($vars): void {
            $walk = static function (array &$list) use (&$walk, $vars): void {
                foreach ($list as $i => $n) {
                    if ($n instanceof Decl) {
                        if (in_array($n->prop, $vars, true)) {
                            unset($list[$i]);
                            continue;
                        }
                        foreach ($vars as $var) {
                            $n->value = str_replace('/ var(' . $var . ')', '', $n->value);
                        }
                    } elseif ($n instanceof Rule) {
                        $walk($n->nodes);
                        $n->nodes = array_values($n->nodes);
                    } elseif ($n instanceof AtRule && $n->nodes !== null) {
                        $walk($n->nodes);
                        $n->nodes = array_values($n->nodes);
                    }
                }
            };
            $walk($nodes);
        };
    }

    /** @param array<string,mixed> $values */
    private static function family(Registry $r, string $name, Closure $fn, array $values = [], ?Closure $sort = null): void
    {
        $r->matchVariants[$name] = [
            'name' => $name,
            'order' => (float)$r->nextVariantOrder(),
            'fn' => $fn,
            'values' => $values,
            'sort' => $sort,
            'stateful' => false,
            // group-*/peer-* variants build the prefixed `.group` themselves
            'respectPrefix' => !(strncmp($name, 'group', 5) === 0 || strncmp($name, 'peer', 4) === 0),
        ];
    }

    /** Tailwind's `compareScreens('min', a, z)` for simple screens: the numeric part of the min-width. */
    private static function minSort(): Closure
    {
        return static fn(array $a, array $z): int => (float)$a['value'] <=> (float)$z['value'];
    }

    /** group-* / peer-* value formatter (port of Tailwind's): `&:hover` => `:merge(.group):hover &`. */
    private static function groupFn(string $kind, string $cls): Closure
    {
        $b = $kind === 'group' ? ' &' : ' ~ &';
        return static function (string $value, array $ctx = []) use ($cls, $b): string {
            $mod = $ctx['modifier'] ?? null;
            $a = ':merge(' . $cls . ($mod !== null && $mod !== '' ? '\\/' . Str::escapeClass($mod) : '') . ')';
            $result = $value;
            if (strpos($result, '&') === false) {
                $result = '&' . $result;
            }
            $start = null;
            $end = null;
            $quotes = 0;
            $n = strlen($result);
            for ($i = 0; $i < $n; $i++) {
                $c = $result[$i];
                if ($c === '&') {
                    $start = $i;
                } elseif ($c === "'" || $c === '"') {
                    $quotes++;
                } elseif ($start !== null && $c === ' ' && $quotes === 0) {
                    $end = $i;
                }
            }
            if ($start !== null && $end === null) {
                $end = $n;
            }
            return substr($result, 0, $start) . $a . substr($result, $start + 1, $end - $start - 1) . $b . substr($result, $end);
        };
    }

    private static function mod(array $ctx): string
    {
        $m = $ctx['modifier'] ?? null;
        return $m !== null && $m !== '' ? '\\/' . $m : '';
    }

    /** Tailwind's normalizeAttributeSelectors: quote bare attribute values. */
    public static function attr(string $value): string
    {
        if (strpos($value, '=') === false) {
            return $value;
        }
        return (string)preg_replace_callback('/(=.*)/s', static function (array $m): string {
            $match = $m[1];
            if (($match[1] ?? '') === "'" || ($match[1] ?? '') === '"') {
                return $match;
            }
            if (strlen($match) > 2) {
                $last = $match[strlen($match) - 1];
                if ($match[strlen($match) - 2] === ' ' && in_array($last, ['i', 'I', 's', 'S'], true)) {
                    return '="' . substr($match, 1, -2) . '" ' . $last;
                }
            }
            return '="' . substr($match, 1) . '"';
        }, $value);
    }

    public static function registerBefore(Registry $r, Theme $theme, Config $cfg): void
    {
        $r->addVariant('*', ['& > *']);

        // Pseudo-elements.
        $r->addVariant('first-letter', ['&::first-letter']);
        $r->addVariant('first-line', ['&::first-line']);
        $r->addVariant('marker', ['& *::marker', '&::marker']);
        $r->variants['marker']->modify = self::removeAlpha(['--tw-text-opacity']);
        $r->addVariant('selection', ['& *::selection', '&::selection']);
        $r->addVariant('file', ['&::file-selector-button']);
        $r->addVariant('placeholder', ['&::placeholder']);
        $r->addVariant('backdrop', ['&::backdrop']);
        $r->addVariant('before', ['&::before'], true);
        $r->addVariant('after', ['&::after'], true);

        // Pseudo-classes.
        $pseudo = [
            'first' => ':first-child', 'last' => ':last-child', 'only' => ':only-child',
            'odd' => ':nth-child(odd)', 'even' => ':nth-child(even)',
            'first-of-type' => ':first-of-type', 'last-of-type' => ':last-of-type', 'only-of-type' => ':only-of-type',
            'visited' => ':visited', 'target' => ':target', 'open' => '[open]',
            'default' => ':default', 'checked' => ':checked', 'indeterminate' => ':indeterminate',
            'placeholder-shown' => ':placeholder-shown', 'autofill' => ':autofill',
            'optional' => ':optional', 'required' => ':required', 'valid' => ':valid', 'invalid' => ':invalid',
            'in-range' => ':in-range', 'out-of-range' => ':out-of-range', 'read-only' => ':read-only',
            'empty' => ':empty', 'focus-within' => ':focus-within', 'hover' => ':hover', 'focus' => ':focus',
            'focus-visible' => ':focus-visible', 'active' => ':active', 'enabled' => ':enabled', 'disabled' => ':disabled',
        ];
        $hoverFormat = $cfg->flag('hoverOnlyWhenSupported') ? '@media (hover: hover) and (pointer: fine) { &:hover }' : '&:hover';
        foreach ($pseudo as $name => $frag) {
            $r->addVariant($name, [$name === 'hover' ? $hoverFormat : '&' . $frag]);
        }
        $r->variants['visited']->modify = self::removeAlpha(['--tw-text-opacity', '--tw-border-opacity', '--tw-bg-opacity']);

        $groupValues = array_map(static fn(string $f) => '&' . $f, $pseudo);
        $groupValues['hover'] = $hoverFormat;
        $prefix = $cfg->prefix;
        self::family($r, 'group', self::groupFn('group', '.' . $prefix . 'group'), $groupValues);
        self::family($r, 'peer', self::groupFn('peer', '.' . $prefix . 'peer'), $groupValues);

        // has-*
        self::family($r, 'has', static fn(string $v) => '&:has(' . $v . ')');
        self::family($r, 'group-has', static fn(string $v, array $c = []) => ':merge(.' . $prefix . 'group' . self::mod($c) . '):has(' . $v . ') &');
        self::family($r, 'peer-has', static fn(string $v, array $c = []) => ':merge(.' . $prefix . 'peer' . self::mod($c) . '):has(' . $v . ') ~ &');

        // aria-* / data-*
        $aria = (array)$theme->get('aria', []);
        $data = (array)$theme->get('data', []);
        self::family($r, 'aria', static fn(string $v) => '&[aria-' . self::attr($v) . ']', $aria);
        self::family($r, 'group-aria', static fn(string $v, array $c = []) => ':merge(.' . $prefix . 'group' . self::mod($c) . ')[aria-' . self::attr($v) . '] &', $aria);
        self::family($r, 'peer-aria', static fn(string $v, array $c = []) => ':merge(.' . $prefix . 'peer' . self::mod($c) . ')[aria-' . self::attr($v) . '] ~ &', $aria);
        self::family($r, 'data', static fn(string $v) => '&[data-' . self::attr($v) . ']', $data);
        self::family($r, 'group-data', static fn(string $v, array $c = []) => ':merge(.' . $prefix . 'group' . self::mod($c) . ')[data-' . self::attr($v) . '] &', $data);
        self::family($r, 'peer-data', static fn(string $v, array $c = []) => ':merge(.' . $prefix . 'peer' . self::mod($c) . ')[data-' . self::attr($v) . '] ~ &', $data);
    }

    public static function registerAfter(Registry $r, Theme $theme, Config $cfg): void
    {
        $mode = $cfg->darkMode;
        $selector = '.dark';
        if (is_array($mode)) {
            $selector = $mode[1] ?? '.dark';
            $mode = $mode[0] ?? 'media';
        }
        if ($mode === false || $mode === null) {
            $mode = 'media';
        }
        $prefix = $cfg->prefix;
        $dark = static function () use ($r, $mode, $selector, $prefix): void {
            if ($mode === 'selector') {
                $selector = SelectorPrefix::apply((string)$selector, $prefix);
                $r->addVariant('dark', ['&:where(' . $selector . ', ' . $selector . ' *)']);
            } elseif ($mode === 'media') {
                $r->addVariant('dark', ['@media (prefers-color-scheme: dark)']);
            } elseif ($mode === 'variant') {
                $r->addVariant('dark', array_map(static fn($f) => is_array($f) ? array_map(static fn($x) => SelectorPrefix::apply((string)$x, $prefix), $f) : SelectorPrefix::apply((string)$f, $prefix), array_values((array)$selector)));
            } elseif ($mode === 'class') {
                $r->addVariant('dark', ['&:is(' . SelectorPrefix::apply((string)$selector, $prefix) . ' *)']);
            }
        };

        // supports-*
        self::family($r, 'supports', static function (string $v): string {
            $check = $v;
            if (preg_match('/^\w*\s*\(/', $check)) {
                return '@supports ' . preg_replace('/\b(and|or|not)\b/', ' $1 ', $check);
            }
            if (strpos($check, ':') === false) {
                $check .= ': var(--tw)';
            }
            if (!(strncmp($check, '(', strlen('(')) === 0 && substr_compare($check, ')', -strlen(')')) === 0)) {
                $check = '(' . $check . ')';
            }
            return '@supports ' . $check;
        }, (array)$theme->get('supports', []));

        // Motion and contrast.
        $r->addVariant('motion-safe', ['@media (prefers-reduced-motion: no-preference)']);
        $r->addVariant('motion-reduce', ['@media (prefers-reduced-motion: reduce)']);
        $r->addVariant('contrast-more', ['@media (prefers-contrast: more)']);
        $r->addVariant('contrast-less', ['@media (prefers-contrast: less)']);

        // `class` mode keeps the pre-3.4 position: dark sorts before the screens.
        $legacyDark = $mode === 'class';
        if ($legacyDark) {
            $dark();
        }

        self::screens($r, $theme, $cfg);

        $r->addVariant('portrait', ['@media (orientation: portrait)']);
        $r->addVariant('landscape', ['@media (orientation: landscape)']);
        $r->addVariant('ltr', ['&:where([dir="ltr"], [dir="ltr"] *)']);
        $r->addVariant('rtl', ['&:where([dir="rtl"], [dir="rtl"] *)']);
        if (!$legacyDark) {
            $dark();
        }
        $r->addVariant('forced-colors', ['@media (forced-colors: active)']);
        $r->addVariant('print', ['@media print']);

        // Arbitrary variants sort after every named one.
        $r->orders['arbitrary'] = (float)$r->nextVariantOrder();
    }

    private static function screenWarning(Config $cfg, bool $simple, bool $valueUnits = false): void
    {
        if (!$simple) {
            $cfg->warn('complex-screen-config', ['The `min-*` and `max-*` variants are not supported with a `screens` configuration containing objects.']);
            return;
        }
        $cfg->warn($valueUnits ? 'minmax-have-mixed-units' : 'mixed-screen-units', ['The `min-*` and `max-*` variants are not supported with a `screens` configuration containing mixed units.']);
    }

    /** max-*, named screens and min-[…] (port of Tailwind's screenVariants). */
    private static function screens(Registry $r, Theme $theme, Config $cfg): void
    {
        $raw = (array)$theme->get('screens', []);
        $areSimple = true;
        foreach ($raw as $v) {
            if (!is_string($v)) {
                $areSimple = false;
            }
        }
        $screens = Screens::normalize($raw);
        $unitOf = static fn(string $v): string => preg_match('/(\D+)$/', $v, $m) ? $m[1] : '(none)';
        $units = [];
        foreach ($screens as $s) {
            foreach ($s['values'] as $v) {
                foreach (['min', 'max'] as $k) {
                    if (isset($v[$k])) {
                        $units[$unitOf((string)$v[$k])] = true;
                    }
                }
            }
        }
        $consistent = count($units) <= 1;
        $canUse = static function (string $value) use (&$units, $unitOf): bool {
            $units[$unitOf($value)] = true;
            return count($units) === 1;
        };

        $simple = [];
        foreach ($screens as $s) {
            $v = $s['values'][0] ?? [];
            if (count($s['values']) === 1 && isset($v['min']) && !isset($v['max']) && !isset($v['raw'])) {
                $simple[$s['name']] = (string)$v['min'];
            }
        }
        $frac = static fn(float $px): float => $px / ($px + 100000.0);

        // max-*: named values are "not min-width", arbitrary values are max-width.
        self::family($r, 'max', static function (string $v, array $ctx = []) use ($areSimple, $consistent, $canUse, $cfg): ?string {
            if (!$areSimple || !$consistent) {
                self::screenWarning($cfg, $areSimple);
                return null;
            }
            if (!empty($ctx['named'])) {
                return '@media not all and (min-width: ' . $v . ')';
            }
            if (!$canUse($v)) {
                self::screenWarning($cfg, true, true);
                return null;
            }
            return '@media (max-width: ' . $v . ')';
        }, $areSimple ? $simple : [], static fn(string $v): float => 1.0 - $frac(Screens::px($v)));
        $r->matchVariants['max']['stateful'] = true; // unit check depends on what was seen before (like Tailwind)

        // Named screens and min-[…] share one slot and are sorted by size when possible.
        $minBase = (float)$r->nextVariantOrder();
        $sortable = $areSimple && $consistent;
        foreach ($screens as $s) {
            $order = $sortable ? $minBase + $frac(Screens::px((string)$s['min'])) : (float)$r->nextVariantOrder();
            $r->addVariant($s['name'], ['@media ' . $s['query']], false, $order);
            if ($sortable) {
                // like Tailwind's `{id: 'min-screens', sort: minSort, value: screen}`: two rules that both use a screen are
                // ordered by size first, whatever other variants they have (`sm:md:p-4` sorts before `md:p-4`)
                $r->variants[$s['name']]->sortOption = ['id' => 'min-screens', 'order' => $order, 'value' => (string)$s['min'], 'modifier' => null, 'sort' => self::minSort()];
            }
        }
        $r->matchVariants['min'] = [
            'order' => $sortable ? $minBase : (float)$r->nextVariantOrder(),
            'fn' => static function (string $v) use ($areSimple, $consistent, $canUse, $cfg): ?string {
                if (!$areSimple || !$consistent) {
                    self::screenWarning($cfg, $areSimple);
                    return null;
                }
                if (!$canUse($v)) {
                    self::screenWarning($cfg, true, true);
                    return null;
                }
                return '@media (min-width: ' . $v . ')';
            },
            'values' => [],
            'name' => 'min-screens',
            'sort' => static fn(string $v): float => $frac(Screens::px($v)) + 1e-9,
            'sortFn' => $sortable ? self::minSort() : null,
            'stateful' => true,
        ];
    }
}
