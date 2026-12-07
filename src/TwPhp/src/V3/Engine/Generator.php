<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Engine;

use Hyva\TwPhp\V3\Config;
use Hyva\TwPhp\Css\AtRule;
use Hyva\TwPhp\Css\Decl;
use Hyva\TwPhp\V3\Css\Functions;
use Hyva\TwPhp\Css\Node;
use Hyva\TwPhp\Css\Rule;
use Hyva\TwPhp\Util\Prof;
use Hyva\TwPhp\Util\Str;

/** Turns a single class-name candidate (`md:hover:-mt-4/50`) into CSS rules. */
final class Generator
{
    private Registry $reg;
    private Config $cfg;
    /** @var array<string,true> */
    private array $invalid = [];
    /** @var array<string,Variant|false> */
    private array $variantCache = [];
    /** @var array<string,int> */
    private array $arbitraryIndex = [];
    private bool $statefulVariant = false;
    private string $sep;
    private string $prefix;
    private Functions $functions;
    private Matcher $matcher;

    public function __construct(Registry $reg, Config $cfg)
    {
        $this->reg = $reg;
        $this->cfg = $cfg;
        $this->sep = $cfg->separator;
        $this->prefix = $cfg->prefix;
        $this->functions = new Functions($cfg->theme);
        $this->matcher = new Matcher($reg, $cfg, $this->functions);
    }

    /**
     * @param bool $final replace the `%C%` placeholder with the escaped candidate class
     * @return list<GenRule>
     */
    /** False after a generate() whose result depends on the rest of the build (so it must not be cached). */
    public bool $cacheable = true;

    public function generate(string $cand, bool $final = true, bool $configImportant = true): array
    {
        $this->cacheable = true;
        if (isset($this->invalid[$cand])) {
            return [];
        }
        $res = $this->build($cand, $final, $configImportant);
        if ($res === null) {
            $this->invalid[$cand] = true;
            return [];
        }
        return $res;
    }

    /** @return list<GenRule>|null */
    private function build(string $cand, bool $final, bool $configImportant = true): ?array
    {
        if ($cand === '' || strlen($cand) > $this->cfg->limits->maxCandidateLength) {
            return null;
        }
        $parts = strpos($cand, $this->sep) !== false ? Str::splitTop($cand, $this->sep) : [$cand];
        $base = array_pop($parts);
        if ($base === '' || $base === null) {
            return null;
        }
        $explicitImportant = false;
        if ($base[0] === '!') {
            $explicitImportant = true;
            $base = (string) substr($base, 1);
            if ($base === '') {
                return null;
            }
        }
        if (Prof::$on) {
            Prof::start('resolveBase');
        }
        $resolved = $this->resolveBase($base);
        if (Prof::$on) {
            Prof::end('resolveBase');
        }
        if ($resolved === null) {
            return null;
        }
        // Variants are resolved after the utility and right-to-left (innermost first), which is the order
        // Tailwind numbers arbitrary variants in.
        if (Prof::$on) {
            Prof::start('variants');
        }
        $variants = [];
        for ($i = count($parts) - 1; $i >= 0; $i--) {
            $v = $this->variant($parts[$i]);
            if ($v === null) {
                return null;
            }
            array_unshift($variants, $v);
        }
        foreach ($variants as $v) {
            if ($v->volatile) {
                $this->cacheable = false;
            }
        }
        if (Prof::$on) {
            Prof::end('variants');
        }
        $out = [];
        foreach ($this->expandVariants($variants) as $combo) {
            // Tailwind ORs variant bits, so the same variant used twice counts once.
            $key = array_values(array_unique(array_map(static fn(Variant $v) => $v->order, $combo)));
            rsort($key);
            foreach ($resolved as $r) {
                if (!empty($r['raw']) && $combo !== []) {
                    continue; // eliminated by Tailwind's finalizeSelector (the class isn't the candidate)
                }
                // `important: true|'#sel'` only affects utilities, never components; `!` always applies.
                $respectImp = $r['respectImportant'] ?? ($r['layer'] === Registry::UTILITIES);
                $important = $explicitImportant || ($configImportant && $this->cfg->important === true && $respectImp);
                $wrapSelector = $configImportant && is_string($this->cfg->important) && $respectImp;
                // Without variants or `!`, Tailwind leaves the rule's selector list untouched.
                $useAll = $combo === [] && !$explicitImportant && !empty($r['all']);
                $nodes = $useAll ? $r['all'] : $r['nodes'];
                if (count($variants) > 0 || count($resolved) > 1 || $useAll) {
                    $nodes = array_map(static fn(Node $n) => clone $n, $nodes);
                }
                if (Prof::$on) {
                    Prof::start('applyVariants');
                }
                // Keyframes travel with their rule (they get wrapped by at-rule variants too, like Tailwind).
                for ($i = count($combo) - 1; $i >= 0; $i--) {
                    $nodes = Variant::apply($combo[$i], $nodes);
                }
                if (Prof::$on) {
                    Prof::end('applyVariants');
                }
                if ($nodes === []) {
                    return null;
                }
                if ($important) {
                    self::markImportant($nodes);
                }
                if (Prof::$on) {
                    Prof::start('finalize');
                }
                $fin = !$final || $this->finalize($nodes, $cand, $wrapSelector, $combo !== []);
                if (Prof::$on) {
                    Prof::end('finalize');
                }
                if (!$fin) {
                    return null;
                }
                $groups = $r['group'] !== null ? [$r['group']] : [];
                if ($r['group'] !== null) {
                    $nodes = array_map(static fn(Node $n) => clone $n, $nodes);
                    self::markDefaults($nodes, (string)$r['group']);
                }
                $layer = $variants === [] ? $r['layer'] : Registry::VARIANTS;
                $gr = new GenRule($layer, $r['layer'], $key, $r['order'], $cand, $nodes, $groups, $r['property'] ?? null);
                foreach ($combo as $cv) {
                    $gr->parallelIndex = max($gr->parallelIndex, $cv->parallelIndex);
                    if ($cv->sortOption !== null) {
                        $gr->sortOptions[] = $cv->sortOption;
                    }
                }
                if ($useAll && !$important && !$wrapSelector) {
                    $gr->sourceId = $r['sid'] ?? null;
                }
                $out[] = $gr;
            }
        }
        return $out;
    }

    /**
     * A variant with several formats (`marker`, `hocus`) sorts each format as its own variant,
     * so every combination becomes a separate rule group.
     *
     * @param list<Variant> $variants
     * @return list<list<Variant>>
     */
    private function expandVariants(array $variants): array
    {
        $combos = [[]];
        foreach ($variants as $v) {
            $alts = [];
            if (count($v->formats) <= 1) {
                $alts[] = $v;
            } else {
                foreach ($v->formats as $i => $f) {
                    // `fn`: which variant function produced the format (each has its own bit); `pi`: index among the
                    // formats one function returned (they share the bit and are ordered by the parallel index)
                    $alt = new Variant($v->order + ($f['fn'] ?? $i) * 0.0005, [$f], $v->addContent, $v->modify);
                    $alt->parallelIndex = (int)($f['pi'] ?? 0);
                    $alt->mutator = $v->mutator;
                    $alts[] = $alt;
                }
            }
            $next = [];
            foreach ($combos as $c) {
                foreach ($alts as $a) {
                    $next[] = array_merge($c, [$a]);
                }
            }
            $combos = $next;
        }
        return $combos;
    }

    /**
     * Tailwind sorts arbitrary variants alphabetically (by their `[...]` text) regardless of the order they
     * were met in. Call this with every generated rule before sorting.
     *
     * @param list<GenRule> $rules
     */
    /** Adds Tailwind's `@defaults <group>;` marker to every rule (outside @keyframes) of a utility. */
    private static function markDefaults(array $nodes, string $group): void
    {
        foreach ($nodes as $n) {
            if ($n instanceof Rule) {
                array_unshift($n->nodes, new AtRule('defaults', $group));
            } elseif ($n instanceof AtRule && $n->nodes !== null && strpos($n->name, 'keyframes') === false) {
                self::markDefaults($n->nodes, $group);
            }
        }
    }

    public function prefix(): string
    {
        return $this->prefix;
    }

    /** @return array<string,float|int> old sort offset => offset of the alphabetical order, for the arbitrary variants seen so far */
    private function arbitraryMap(): array
    {
        $names = array_map('strval', array_keys($this->arbitraryIndex));
        usort($names, 'strcmp');
        $base = $this->reg->orders['arbitrary'];
        $map = [];
        foreach ($names as $rank => $name) {
            $map[(string)($base + $this->arbitraryIndex[$name])] = $base + $rank + 1;
        }
        return $map;
    }

    /**
     * Tailwind's remapArbitraryVariantOffsets() for the sort key of a single rule (used by `@apply`, which sorts the rules it
     * inserts with the arbitrary variants recorded so far in alphabetical order).
     *
     * @param list<float|int> $key descending variant offsets
     * @return list<float|int>
     */
    public function remapVariantKey(array $key): array
    {
        if ($this->arbitraryIndex === []) {
            return $key;
        }
        $map = $this->arbitraryMap();
        $changed = false;
        foreach ($key as $i => $k) {
            if (isset($map[(string)$k])) {
                $key[$i] = $map[(string)$k];
                $changed = true;
            }
        }
        if ($changed) {
            rsort($key);
        }
        return $key;
    }

    public function remapArbitraryVariants(array $rules): void
    {
        if ($this->arbitraryIndex === []) {
            return;
        }
        $map = $this->arbitraryMap();
        foreach ($rules as $r) {
            $changed = false;
            foreach ($r->variantKey as $i => $k) {
                $key = (string)$k;
                if (isset($map[$key])) {
                    $r->variantKey[$i] = $map[$key];
                    $changed = true;
                }
            }
            if ($changed) {
                rsort($r->variantKey);
            }
        }
    }

    /** @param list<Node> $nodes */
    private function finalize(array $nodes, string $cand, bool $wrapSelector, bool $variants = false): bool
    {
        $valid = true;
        if (Prof::$on) {
            Prof::start('f.escape');
        }
        $cls = '.' . Str::escapeClass($cand);
        if (Prof::$on) {
            Prof::end('f.escape');
        }
        $imp = $wrapSelector ? $this->cfg->important : null;
        $walk = static function (Node $n) use (&$walk, $cls, $imp, &$valid, $variants): void {
            if ($n instanceof Rule) {
                if (strpos($n->selector, '%C%') !== false || strpos($n->selector, "\x01") !== false) {
                    if ($variants && strpos($n->selector, "\x01") === false) {
                        // Tailwind runs every rule of a variant candidate through finalizeSelector, also when the variants only wrap
                        // at-rules: the candidate class then counts as the (trivial) variant region of its compound selector
                        $n->selector = str_replace('%C%', "\x01%C%\x02", $n->selector);
                    }
                    if (Prof::$on) {
                        Prof::start('f.clean');
                    }
                    $sel = str_replace('%C%', $cls, Variant::clean(SelectorReorder::apply($n->selector)));
                    if (Prof::$on) {
                        Prof::end('f.clean');
                    }
                    if ($imp !== null) {
                        $parts = [];
                        foreach (Str::splitTop($sel, ',') as $p) {
                            $parts[] = self::importantSelector(trim($p), $imp);
                        }
                        $sel = implode(', ', $parts);
                    }
                    $n->selector = $sel;
                    if (Prof::$on) {
                        Prof::start('f.valid');
                    }
                    if (!Str::validSelector($sel)) {
                        $valid = false;
                    }
                    if (Prof::$on) {
                        Prof::end('f.valid');
                    }
                }
            } elseif ($n instanceof AtRule && $n->nodes !== null) {
                foreach ($n->nodes as $c) {
                    $walk($c);
                }
            }
        };
        foreach ($nodes as $n) {
            $walk($n);
        }
        return $valid;
    }

    /** Tailwind's applyImportantSelector: wrap in :is() when there is a top-level combinator. */
    private static function importantSelector(string $sel, string $important): string
    {
        if (preg_match(Variant::TERMINAL_NOT_JUMPABLE, $sel) === 1) {
            // a pseudo-element the string handling below does not know (`::file-selector-button`): the faithful port decides
            try {
                return \Hyva\TwPhp\V3\Css\Pseudo::applyImportant($sel, $important);
            } catch (\InvalidArgumentException $e) {
                // fall through to the string version
            }
        }
        $tail = '';
        $re = '/(' . implode('|', array_map(static fn($p) => preg_quote($p, '/'), Variant::JUMPABLE)) . ')$/';
        while (preg_match($re, $sel, $m)) {
            $tail = $m[1] . $tail;
            $sel = (string) substr($sel, 0, -strlen($m[1]));
        }
        if (self::hasCombinator($sel)) {
            $sel = ':is(' . $sel . ')';
        }
        return $important . ' ' . $sel . $tail;
    }

    private static function hasCombinator(string $s): bool
    {
        $depth = 0;
        $q = '';
        $n = strlen($s);
        for ($i = 0; $i < $n; $i++) {
            $c = $s[$i];
            if ($c === '\\') {
                $i++;
                continue;
            }
            if ($q !== '') {
                if ($c === $q) {
                    $q = '';
                }
                continue;
            }
            if ($c === '"' || $c === "'") {
                $q = $c;
            } elseif ($c === '(' || $c === '[') {
                $depth++;
            } elseif ($c === ')' || $c === ']') {
                $depth--;
            } elseif ($depth === 0 && ($c === ' ' || $c === '>' || $c === '+' || $c === '~')) {
                return true;
            }
        }
        return false;
    }

    /** @param list<Node> $nodes */
    private static function markImportant(array $nodes): void
    {
        foreach ($nodes as $n) {
            if ($n instanceof Decl) {
                $n->important = true;
            } elseif ($n instanceof Rule) {
                self::markImportant($n->nodes);
            } elseif ($n instanceof AtRule && $n->nodes !== null && strpos($n->name, 'keyframes') === false) {
                self::markImportant($n->nodes);
            }
        }
    }

    // ------------------------------------------------------------------ utilities

    /** @return list<array{nodes:list<Node>,layer:int,order:int,group:?string}>|null */
    private function resolveBase(string $base): ?array
    {
        if ($this->prefix === '') {
            return $this->matcher->resolve($base);
        }
        // Utilities that respect the prefix are only reachable through it; user `@layer` rules, arbitrary
        // properties and `respectPrefix: false` plugins match without it.
        $out = $this->matcher->resolve($base, false) ?? [];
        $neg = $base[0] === '-';
        $b = $neg ? (string) substr($base, 1) : $base;
        if ($b !== '' && strncmp($b, $this->prefix, strlen($this->prefix)) === 0) {
            $rest = (string) substr($b, strlen($this->prefix));
            if ($rest !== '') {
                foreach ($this->matcher->resolve(($neg ? '-' : '') . $rest, true) ?? [] as $r) {
                    $out[] = $r;
                }
            }
        }
        return $out === [] ? null : $out;
    }

    // ------------------------------------------------------------------ variants

    private function variant(string $name): ?Variant
    {
        if (isset($this->variantCache[$name])) {
            return $this->variantCache[$name] ?: null;
        }
        $v = $name === '' ? null : $this->resolveVariant($name);
        if (!$this->statefulVariant) {
            $this->variantCache[$name] = $v ?? false;
        }
        $this->statefulVariant = false;
        return $v;
    }

    private function resolveVariant(string $name): ?Variant
    {
        $r = $this->reg;
        if (isset($r->variants[$name])) {
            return $r->variants[$name];
        }
        if ($name[0] === '[' && substr_compare($name, ']', -strlen(']')) === 0) {
            return $this->arbitraryVariant((string) substr($name, 1, -1), $name);
        }
        // `@md`, `@[400px]`, `@md/main`: the `@` variant has no dash before its value
        if ($name[0] === '@' && isset($r->matchVariants['@'])) {
            $v = $this->matchVariant($r->matchVariants['@'], (string) substr($name, 1));
            if ($v !== null) {
                return $v;
            }
        }
        // a matchVariant used without a value falls back to its DEFAULT value
        $slashAt = Str::lastTop($name, '/');
        $bare = $slashAt === null ? $name : (string) substr($name, 0, $slashAt);
        if (isset($r->matchVariants[$bare]) && array_key_exists('DEFAULT', $r->matchVariants[$bare]['values'])) {
            $v = $this->matchVariant($r->matchVariants[$bare], 'DEFAULT' . ($slashAt === null ? '' : (string) substr($name, $slashAt)));
            if ($v !== null) {
                return $v;
            }
        }
        // prefix-arg style variants (min-[..], aria-checked, data-[..], supports-[..], has-[..], max-md …)
        $positions = [];
        $b = strpos($name, '-[');
        if ($b !== false) {
            $positions[] = $b;
        }
        for ($i = strlen($name) - 1; $i > 0; $i--) {
            if ($name[$i] === '-' && $i !== $b) {
                $positions[] = $i;
            }
        }
        foreach ($positions as $pos) {
            $prefix = (string) substr($name, 0, $pos);
            $mv = $r->matchVariants[$prefix] ?? null;
            if ($mv === null) {
                continue;
            }
            $v = $this->matchVariant($mv, (string) substr($name, $pos + 1));
            if ($v !== null) {
                return $v;
            }
        }
        return null;
    }

    private function matchVariant(array $mv, string $arg): ?Variant
    {
        $mod = null;
        $named = false;
        $arbitrary = false;
        $slash = Str::lastTop($arg, '/');
        if ($slash !== null) {
            $mod = (string) substr($arg, $slash + 1);
            $arg = (string) substr($arg, 0, $slash);
        }
        if ($arg !== '' && $arg[0] === '[' && substr_compare($arg, ']', -strlen(']')) === 0) {
            $value = Str::normalize((string) substr($arg, 1, -1));
            $arbitrary = true;
        } elseif (array_key_exists($arg, $mv['values'])) {
            $raw = $mv['values'][$arg];
            // JavaScript `null`/`undefined` values are passed through untouched
            $value = ($raw === null || is_array($raw)) ? $raw : (string)$raw;
            $named = true;
        } else {
            return null;
        }
        if (!empty($mv['stateful'])) {
            $this->statefulVariant = true;
        }
        $fmt = ($mv['fn'])($value, ['modifier' => $mod, 'named' => $named]);
        if ($fmt === null || $fmt === []) {
            return null;
        }
        $sortOption = null;
        if (!empty($mv['sortFn'])) {
            // pairwise comparator (JavaScript `sort`): applied when rules are ordered, see GenRule::compareSortOptions()
            $frac = 0.5;
            $sortOption = ['id' => (string)($mv['name'] ?? ''), 'order' => (float)$mv['order'] + $frac, 'value' => $value, 'modifier' => $mod, 'sort' => $mv['sortFn']];
        } elseif ($mv['sort'] !== null) {
            $frac = (float)($mv['sort'])($value, $arbitrary);
        } else {
            // Like Tailwind: each named value is its own variant (in `values` order); arbitrary values come last.
            $pos = $named ? (int)array_search($arg, array_map('strval', array_keys($mv['values'])), true) + 1 : count($mv['values']) + 1;
            $frac = $pos / 1000.0;
        }
        $frac = max(0.0, min(0.999, $frac));
        $fmts = (array)$fmt;
        if (!empty($mv['plugin']) && $this->prefix !== '') {
            $fmts = array_map(fn($f) => \Hyva\TwPhp\Util\SelectorPrefix::apply((string)$f, $this->prefix), $fmts);
        }
        $variant = new Variant($mv['order'] + $frac, array_map([Variant::class, 'parseFormat'], $fmts));
        $variant->sortOption = $sortOption;
        $variant->volatile = !empty($mv['stateful']) || $sortOption !== null;
        return $variant;
    }

    private function arbitraryVariant(string $inner, string $raw): ?Variant
    {
        $inner = Str::normalize($inner);
        if (Matcher::unsafeValue($inner)) {
            return null;
        }
        if ($inner !== '' && $inner[0] !== '@' && !Str::validSelector($inner)) {
            return null;
        }
        // Tailwind: "We do not support multiple selectors for arbitrary variants"
        if ($inner === '' || count(Str::splitTop($inner, ',')) > 1 || (strpos($inner, '&') === false && $inner[0] !== '@')) {
            return null;
        }
        // Every distinct arbitrary variant gets its own position, in order of first use (candidates are
        // processed alphabetically), like Tailwind.
        $idx = $this->arbitraryIndex[$raw] ??= count($this->arbitraryIndex) + 1;
        $variant = new Variant($this->reg->orders['arbitrary'] + $idx, [Variant::parseFormat($inner)]);
        $variant->volatile = true;
        return $variant;
    }

    // ------------------------------------------------------------------ enumeration

    /**
     * Every class name the registered utilities can produce (used for pattern safelists).
     *
     * @return list<string>
     */
    public function allClassNames(): array
    {
        $out = [];
        $p = $this->prefix;
        foreach ($this->reg->statics as $name => $_) {
            $out[] = $p . $name;
        }
        foreach ($this->reg->matches as $prefix => $defs) {
            foreach ($defs as $def) {
                if ($def['modifiers'] === null && $def['types'] === ['any'] && $def['values'] === []) {
                    continue;
                }
                foreach ($def['values'] as $k => $_) {
                    $k = (string)$k;
                    $cls = $k === 'DEFAULT' ? $p . $prefix : $p . $prefix . '-' . $k;
                    $out[] = $cls;
                    if ($def['negative'] && $k !== 'DEFAULT') {
                        $out[] = '-' . $cls;
                    }
                }
            }
        }
        return array_values(array_unique($out));
    }

    /**
     * Port of Tailwind's safelist handling: expands string entries and `{pattern, variants}` entries into candidates.
     *
     * @param list<mixed> $items
     * @return list<string>
     */
    public function safelistCandidates(array $items): array
    {
        $out = [];
        $checks = [];
        foreach ($items as $item) {
            if ($item === null || $item === false || $item === '' || $item === 0) {
                continue;
            }
            if (is_string($item)) {
                $out[] = $item;
            } elseif (is_array($item) && isset($item['pattern'])) {
                $checks[] = $item;
            } elseif (is_array($item) && isset($item['__regex'])) {
                $this->cfg->warn('root-regex', [
                    'Regular expressions in `safelist` work differently in Tailwind CSS v3.0.',
                    'Update your `safelist` configuration to eliminate this warning.',
                    'https://tailwindcss.com/docs/content-configuration#safelisting-classes',
                ]);
            }
        }
        if ($checks === []) {
            return $out;
        }
        $sep = $this->cfg->separator;
        $p = $this->prefix;
        $pl = strlen($p);
        $counts = [];
        $important = false;
        foreach ($checks as $c) {
            $src = (string)$c['pattern'];
            $important = $important || strpos($src, '!') !== false;
            $counts[$src] = 0;
        }
        $opacity = array_keys((array)$this->cfg->theme->get('opacity', []));
        $format = static function (string $prefix, string $key): string {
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
        };
        $classList = [];
        foreach ($this->reg->statics as $name => $_) {
            $classList[] = [$p . $name];
        }
        foreach ($this->reg->matches as $prefix => $defs) {
            foreach ($defs as $def) {
                $classes = [];
                foreach (array_keys((array)$def['values']) as $k) {
                    $classes[] = $format($p . $prefix, (string)$k);
                }
                if ($def['negative']) {
                    $classes = array_merge($classes, array_map(static fn($c) => '-' . $c, $classes));
                    $classes = array_merge($classes, array_map(static fn($c) => substr($c, 0, $pl) . '-' . substr($c, $pl), $classes));
                }
                foreach ($def['types'] as $t) {
                    if ($t['type'] === 'color') {
                        $more = [];
                        foreach ($classes as $c) {
                            foreach ($opacity as $o) {
                                $more[] = $c . '/' . $o;
                            }
                        }
                        $classes = array_merge($classes, $more);
                        break;
                    }
                }
                if ($important && ($def['respectImportant'] ?? false)) {
                    $classes = array_merge($classes, array_map(static fn($c) => '!' . $c, $classes));
                }
                $classList[] = $classes;
            }
        }
        foreach ($classList as $utils) {
            foreach ($utils as $util) {
                foreach ($checks as $c) {
                    if (!@preg_match((string)$c['pattern'], $util)) {
                        continue;
                    }
                    $counts[(string)$c['pattern']]++;
                    $out[] = $util;
                    foreach ($c['variants'] ?? [] as $v) {
                        $out[] = $v . $sep . $util;
                    }
                }
            }
        }
        foreach ($counts as $src => $n) {
            if ($n === 0) {
                $this->cfg->warn('safelist-pattern-unmatched', ["The safelist pattern `$src` doesn't match any Tailwind CSS classes.", 'Fix this pattern or remove it from your `safelist` configuration.', 'https://tailwindcss.com/docs/content-configuration#safelisting-classes']);
            }
        }
        return $out;
    }
}
