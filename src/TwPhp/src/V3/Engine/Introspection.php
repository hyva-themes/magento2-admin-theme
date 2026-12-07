<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Engine;

use Closure;
use Hyva\TwPhp\V3\Config;
use Hyva\TwPhp\V3\Css\VariantSelector;
use Hyva\TwPhp\Util\Str;

/**
 * The tooling-oriented APIs of Tailwind's context (getClassList, getClassOrder, getVariants), as used by editor
 * extensions and class sorters.
 */
final class Introspection
{
    private Registry $reg;
    private Config $cfg;

    public function __construct(Registry $reg, Config $cfg)
    {
        $this->reg = $reg;
        $this->cfg = $cfg;
    }

    /**
     * Every class the configuration can generate (without variants), in registration order.
     *
     * @return list<string|array{0:string,1:array{modifiers:list<string>}}>
     */
    public function classList(bool $includeMetadata = false): array
    {
        $p = $this->cfg->prefix;
        $entries = [];
        $seq = 0;
        foreach ($this->reg->statics as $name => $defs) {
            foreach ($defs as $d) {
                $entries[] = [$d['order'], $seq++, 'static', ($d['respectPrefix'] ?? true ? $p : '') . $name, $d];
            }
        }
        foreach ($this->reg->matches as $prefix => $defs) {
            foreach ($defs as $d) {
                $entries[] = [$d['order'], $seq++, 'match', (($d['respectPrefix'] ?? true) ? $p : '') . $prefix, $d];
            }
        }
        usort($entries, static fn($a, $b) => $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);
        $opacity = array_map('strval', array_keys((array)$this->cfg->theme->get('opacity', [])));
        $out = [];
        $seen = [];
        $add = static function ($item) use (&$out, &$seen): void {
            $key = is_array($item) ? $item[0] : $item;
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $out[] = $item;
            }
        };
        foreach ($entries as [, , $kind, $name, $d]) {
            if ($kind === 'static') {
                $add($name);
                continue;
            }
            $modifiers = [];
            if (is_array($d['modifiers'] ?? null)) {
                $modifiers = self::jsKeys($d['modifiers']);
            }
            foreach ($d['types'] ?? [] as $t) {
                if (($t['type'] ?? '') === 'color') {
                    $modifiers = array_merge($modifiers, $opacity);
                    break;
                }
            }
            $negatives = [];
            foreach ((array)($d['values'] ?? []) as $key => $value) {
                if ($value === null) {
                    continue;
                }
                $cls = self::formatClass($name, (string)$key);
                $add($includeMetadata && $modifiers !== [] ? [$cls, ['modifiers' => $modifiers]] : $cls);
                if (!empty($d['negative']) && is_scalar($value) && Str::negate((string)$value) !== null) {
                    $neg = self::formatClass($name, '-' . $key);
                    $negatives[] = $includeMetadata && $modifiers !== [] ? [$neg, ['modifiers' => $modifiers]] : $neg;
                }
            }
            foreach ($negatives as $n) {
                $add($n);
            }
        }
        return $out;
    }

    /**
     * Object.keys() order: integer-like keys ascending first, then the others in insertion order.
     *
     * @param array<int|string,mixed> $a
     * @return list<string>
     */
    private static function jsKeys(array $a): array
    {
        $ints = [];
        $rest = [];
        foreach (array_keys($a) as $k) {
            if (is_int($k) || (is_string($k) && preg_match('/^(0|[1-9]\d*)$/', $k))) {
                $ints[] = (int)$k;
            } else {
                $rest[] = (string)$k;
            }
        }
        sort($ints);
        return array_merge(array_map('strval', $ints), $rest);
    }

    private static function formatClass(string $prefix, string $key): string
    {
        if ($key === 'DEFAULT') {
            return $prefix;
        }
        if ($key === '-' || $key === '-DEFAULT') {
            return '-' . $prefix;
        }
        if ($key[0] === '-') {
            return '-' . $prefix . $key;
        }
        if ($key[0] === '/') {
            return $prefix . $key;
        }
        return $prefix . '-' . $key;
    }

    /**
     * Sort position of every class in the generated stylesheet (null for classes that generate nothing).
     *
     * @param list<string> $classes
     * @return list<array{0:string,1:?int}>
     */
    public function classOrder(array $classes, Generator $gen): array
    {
        $sorted = array_values(array_unique($classes));
        sort($sorted, SORT_STRING);
        $order = array_fill_keys($sorted, null);
        $rules = [];
        foreach ($sorted as $cand) {
            foreach ($gen->generate($cand) as $r) {
                $rules[] = $r;
            }
        }
        $gen->remapArbitraryVariants($rules);
        $indexed = [];
        foreach ($rules as $i => $r) {
            $indexed[] = [$r, $i];
        }
        usort($indexed, static fn($a, $b) => GenRule::compare($a[0], $b[0]) ?: $a[1] <=> $b[1]);
        $darkMode = $this->cfg->darkMode;
        $darkClass = is_array($darkMode) ? (string)($darkMode[1] ?? 'dark') : 'dark';
        $parasites = [$this->cfg->prefix . $darkClass, $this->cfg->prefix . 'group', $this->cfg->prefix . 'peer'];
        $idx = count($parasites);
        foreach ($indexed as [$r]) {
            if ($order[$r->candidate] === null) {
                $order[$r->candidate] = $idx++;
            }
        }
        $out = [];
        foreach ($classes as $c) {
            $o = $order[$c] ?? null;
            if ($o === null && ($pi = array_search($c, $parasites, true)) !== false) {
                $o = $pi;
            }
            $out[] = [$c, $o];
        }
        return $out;
    }

    /**
     * Variants with the selectors they produce: `selectors(['modifier' => …, 'value' => …])`.
     *
     * @return list<array{name:string,isArbitrary:bool,values:list<string>,hasDash:bool,selectors:Closure}>
     */
    public function variants(Generator $gen): array
    {
        $out = [];
        foreach ($this->reg->variants as $name => $v) {
            if (!empty($v->internal)) {
                continue;
            }
            $out[] = [
                'name' => (string)$name,
                'isArbitrary' => false,
                'values' => [],
                'hasDash' => $name !== '@',
                'selectors' => fn(array $args = []): array => $this->selectorsOf($v->formats),
            ];
        }
        foreach ($this->reg->matchVariants as $name => $mv) {
            if ((strncmp((string)$name, 'group-', 6) === 0 || strncmp((string)$name, 'peer-', 5) === 0) && empty($mv['plugin'])) {
                continue; // folded into `group` / `peer` (Tailwind exposes one variant for each)
            }
            $out[] = [
                'name' => (string)$name,
                'isArbitrary' => true,
                'values' => self::jsKeys((array)($mv['values'] ?? [])),
                'hasDash' => $name !== '@',
                'selectors' => function (array $args = []) use ($mv, $name): array {
                    $mod = $args['modifier'] ?? null;
                    $value = $args['value'] ?? null;
                    $isArbitrary = $value !== null && !array_key_exists($value, (array)($mv['values'] ?? []));
                    $raw = $value === null ? null : ((array)($mv['values'] ?? []))[$value] ?? Str::normalize((string)$value);
                    $r = ($mv['fn'])($raw === null ? '' : $raw, ['modifier' => $mod]);
                    $respect = !$isArbitrary && ($mv['respectPrefix'] ?? true);
                    return $this->selectorsOfStrings(array_map(static fn($s) => [(string)$s], $r === null ? [] : (array)$r), $respect);
                },
            ];
        }
        return $out;
    }

    /**
     * @param list<array<string,mixed>> $formats parsed format entries of a Variant
     * @return list<string>
     */
    private function selectorsOf(array $formats): array
    {
        $strings = [];
        foreach ($formats as $f) {
            $strings[] = [self::formatToString($f)];
        }
        return $this->selectorsOfStrings($strings, true);
    }

    /** @param array<string,mixed> $f */
    private static function formatToString(array $f): string
    {
        if ($f['t'] === 'sel') {
            return $f['s'];
        }
        if ($f['t'] === 'at') {
            return trim('@' . $f['name'] . ' ' . $f['params']);
        }
        $s = '';
        foreach (array_reverse($f['steps']) as $step) {
            $s = $step['t'] === 'sel' ? $step['s'] : trim('@' . $step['name'] . ' ' . $step['params']) . ' { ' . ($s === '' ? '&' : $s) . ' }';
        }
        return $s;
    }

    /**
     * @param list<list<string>> $formatStrings one list per variant function (several formats are composed)
     * @return list<string>
     */
    private function selectorsOfStrings(array $formatStrings, bool $respectPrefix): array
    {
        $out = [];
        foreach ($formatStrings as $formats) {
            $out[] = $this->compose($formats, $respectPrefix);
        }
        return $out;
    }

    /** @param list<string> $formats */
    private function compose(array $formats, bool $respectPrefix): string
    {
        $candidate = 'TAILWINDPLACEHOLDER';
        $items = array_map(static fn($f) => ['format' => trim((string)$f), 'respectPrefix' => $respectPrefix], $formats);
        $textual = false;
        foreach ($items as $i) {
            if ($i['format'] !== '' && ($i['format'][0] === '@' || strpos($i['format'], '{') !== false)) {
                $textual = true;
            }
        }
        if ($textual) {
            // formats that contain at-rules are composed as text (each `&` stands for what came before)
            $cur = '&';
            foreach ($items as $i) {
                $f = $i['format'];
                $cur = strpos($f, '&') !== false ? str_replace('&', $cur, $f) : $f;
            }
            return trim((string)preg_replace('/\s*\{\s*&\s*\}\s*$/', '', $cur));
        }
        try {
            $sel = VariantSelector::finalize('.' . $candidate, $items, $candidate, null, $this->cfg->separator, $this->cfg->prefix);
        } catch (\InvalidArgumentException $e) {
            return '';
        }
        return trim(str_replace('.' . $candidate, '&', (string)$sel));
    }
}
