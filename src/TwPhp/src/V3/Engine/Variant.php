<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Engine;

use Hyva\TwPhp\Css\AtRule;
use Hyva\TwPhp\Css\Decl;
use Hyva\TwPhp\Css\Node;
use Hyva\TwPhp\V3\Css\Pseudo;
use Hyva\TwPhp\Css\Rule;
use Hyva\TwPhp\V3\Css\Selector;
use Hyva\TwPhp\Util\Str;

/**
 * A resolved variant: one or more "formats" that rewrite a rule.
 *
 *  - selector format: `&:hover`, `:merge(.group):hover &`, `.dark &`
 *  - at-rule format:  `@media (min-width: 640px)`, `@media (hover: hover) { &:hover }`
 */
final class Variant
{
    public float $order;
    public array $formats;
    public bool $addContent = false;
    /** Parallel index of this alternative (single variant function returning several formats). */
    public int $parallelIndex = 0;
    /** True when the variant's position depends on the build (arbitrary variants, stateful unit checks): never cached. */
    public bool $volatile = false;
    /** @var array{id:string,order:float,value:mixed,modifier:?string,sort:\Closure}|null pairwise sort info of a `matchVariant(..., {sort})` use */
    public ?array $sortOption = null;
    /** @var (\Closure(int,list<Node>):list<Node>)|null applies a rule-mutating JavaScript variant function (see format `mut`) */
    public ?\Closure $mutator = null;
    /**
     * @var \Closure(list<Node>):void|null
     */
    public ?\Closure $modify = null;
    /** Pseudo-elements Tailwind moves to the end of the whole selector (others stay with their compound). */
    private const MERGE = '/:merge\(((?:[^()]++|\((?1)\))*+)\)/';

    /** A `::pseudo-element` that is not one of the jumpable ones (those are handled by the string markers). */
    public const TERMINAL_NOT_JUMPABLE = '/::(?!(?:after|backdrop|before|first-letter|first-line|marker|placeholder|selection)(?![\w-]))[\w-]+/';

    public const JUMPABLE = ['::after', '::backdrop', '::before', '::first-letter', '::first-line', '::marker', '::placeholder', '::selection'];

    /** @param list<array{t:string,s?:string,name?:string,params?:string,inner?:?string}> $formats */
    /** @param (\Closure(list<Node>):void)|null $modify mutates the rule nodes before formats are applied */
    public function __construct(float $order, array $formats, bool $addContent = false, ?\Closure $modify = null)
    {
        $this->order = $order;
        $this->formats = $formats;
        $this->addContent = $addContent;
        $this->modify = $modify;
    }

    /**
     * Resolve the markers added while composing selector variants: region markers (\x01 \x02) are dropped
     * and moved pseudo-elements (\x03..\x04) go to the end of each selector, before any pseudo-element
     * the selector already ended with.
     */
    public static function clean(string $selector): string
    {
        // (or a pseudo-element inside the region itself: a format like `&::before:hover`, where it is not the last node)
        $needsPort = (bool)preg_match(self::TERMINAL_NOT_JUMPABLE, $selector) || (strpos($selector, '::') !== false && preg_match('/\x01[^\x02]*::/', (string)preg_replace('/\x03.*?\x04/s', '', $selector)) === 1);
        if ($needsPort) {
            // a terminal pseudo-element that is not "jumpable" (`::file-selector-button`, `::part()`, an unknown `::x`) takes part
            // in the composition: the faithful port of movePseudos decides where everything goes (rare, so the slower path)
            $selector = (string)preg_replace('/\x02((?:\x03.*?\x04)*)/s', "\x02\$1", $selector);
            $selector = str_replace(["\x01", "\x02", "\x03", "\x04"], '', $selector);
            $parts = [];
            try {
                foreach (Selector::parse($selector) as $sel) {
                    $parts[] = Pseudo::move($sel);
                }
            } catch (\InvalidArgumentException $e) {
                // not a selector (the caller rejects the candidate): hand the text back
                return str_replace(["\x05"], '', str_replace("\x06", ' ', $selector));
            }
            return (string)preg_replace_callback(self::MERGE, static fn(array $m) => $m[1], Selector::stringify($parts));
        }
        $selector = str_replace(["\x01", "\x02", "\x05"], '', str_replace("\x06", ' ', $selector));
        if (strpos($selector, "\x03") !== false) {
            $parts = [];
            foreach (Str::splitTop($selector, ',') as $part) {
                $moved = '';
                $part = (string)preg_replace_callback('/\x03(.*?)\x04/s', static function (array $m) use (&$moved): string {
                    $moved .= $m[1];
                    return '';
                }, trim($part));
                $trailing = '';
                if (preg_match('/((?:::[\w-]+(?:\([^)]*\))?)+)$/', $part, $t)) {
                    $trailing = $t[1];
                    $part = (string) substr($part, 0, -strlen($trailing));
                }
                $parts[] = $part . $moved . $trailing;
            }
            $selector = implode(', ', $parts);
        }
        return (string)preg_replace_callback(self::MERGE, static fn(array $m) => $m[1], $selector);
    }

    /**
     * Port of Tailwind's parseVariant()/parseVariantFormatString(): a format string is split at its top-level braces
     * into at-rule wrappers and selector formats (`@media screen{@media(hover:hover){&:hover}}`).
     *
     * @return array{t:string,s?:string,name?:string,params?:string,steps?:list<array>}
     */
    public static function parseFormat(string $f): array
    {
        $f = trim((string)preg_replace('/\s{1,}/', ' ', str_replace("\n", '', $f)));
        $parts = [];
        $cur = '';
        $depth = 0;
        for ($i = 0, $n = strlen($f); $i < $n; $i++) {
            $c = $f[$i];
            if ($c === '\\') {
                $cur .= '\\' . ($f[++$i] ?? '');
            } elseif ($c === '{') {
                $depth++;
                $parts[] = trim($cur);
                $cur = '';
            } elseif ($c === '}') {
                if (--$depth < 0) {
                    throw new \Hyva\TwPhp\CompileException('Your { and } are unbalanced.');
                }
                $parts[] = trim($cur);
                $cur = '';
            } else {
                $cur .= $c;
            }
        }
        if ($cur !== '') {
            $parts[] = trim($cur);
        }
        $steps = [];
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            if ($part[0] === '@' && preg_match('/^@([^\s({]*)(.*)$/s', $part, $m)) {
                $steps[] = ['t' => 'at', 'name' => $m[1], 'params' => trim($m[2])];
            } else {
                $steps[] = ['t' => 'sel', 's' => $part];
            }
        }
        if (count($steps) === 1) {
            return $steps[0];
        }
        return ['t' => 'chain', 'steps' => $steps];
    }

    /**
     * Each format produces its own copy of the rule(s), like Tailwind
     * (`['&:hover', '&:focus']` => two rules).
     *
     * @param list<Node> $nodes nodes using the `%C%` candidate placeholder
     * @return list<Node>
     */
    public static function apply(self $v, array $nodes): array
    {
        $out = [];
        $last = count($v->formats) - 1;
        foreach ($v->formats as $i => $f) {
            $copy = $i === $last ? $nodes : self::cloneAll($nodes);
            if ($v->modify !== null) {
                ($v->modify)($copy);
            }
            if (isset($f['mut']) && $v->mutator !== null) {
                $copy = ($v->mutator)((int)$f['mut'], $copy);
            }
            if ($f['t'] === 'sel') {
                foreach (self::mapSelectors($copy, $f['s'], $v->addContent) as $n) {
                    $out[] = $n;
                }
                continue;
            }
            $steps = $f['t'] === 'chain' ? $f['steps'] : [$f];
            $hasSel = false;
            foreach ($steps as $st) {
                $hasSel = $hasSel || $st['t'] === 'sel';
            }
            if (!$hasSel && $v->addContent) {
                $copy = self::mapSelectors($copy, '&', true);
            }
            // innermost step first: selector formats rewrite the rules, at-rules wrap what is there so far
            foreach (array_reverse($steps) as $st) {
                if ($st['t'] === 'sel') {
                    $copy = self::mapSelectors($copy, $st['s'], $v->addContent);
                } else {
                    $copy = [new AtRule($st['name'], $st['params'], $copy)];
                }
            }
            foreach ($copy as $n) {
                $out[] = $n;
            }
        }
        return $out;
    }

    /** @param list<Node> $nodes */
    private static function cloneAll(array $nodes): array
    {
        return array_map(static fn(Node $n) => clone $n, $nodes);
    }

    /**
     * Selector variants compose like Tailwind's: the part of the selector that stands for the
     * candidate class is a "region" (between \x01 and \x02); each variant wraps the whole region,
     * and trailing pseudo-elements are moved to the end of the selector.
     *
     * @param list<Node> $nodes
     * @return list<Node>
     */
    private static function mapSelectors(array $nodes, string $sel, bool $addContent): array
    {
        $fmt = $sel;
        $pseudo = '';
        $jumpable = false;
        if (preg_match('/^(.*?)(::[\w-]+(?:\([^)]*\))?)$/s', $fmt, $m)) {
            $fmt = $m[1];
            $pseudo = $m[2];
            $jumpable = in_array($pseudo, self::JUMPABLE, true);
        }
        foreach ($nodes as $n) {
            self::mapNode($n, $sel, $fmt, $pseudo, $jumpable, $addContent);
        }
        return $nodes;
    }

    private static function mapNode(Node $n, string $full, string $fmt, string $pseudo, bool $jumpable, bool $addContent): void
    {
        if ($n instanceof Rule) {
            if (strpos($n->selector, '%C%') === false && strpos($n->selector, "\x01") === false) {
                return;
            }
            $sel = $n->selector;
            if (strpos($sel, "\x01") === false) {
                $sel = str_replace('%C%', "\x01%C%\x02", $sel);
            }
            // A jumpable pseudo-element is moved to the end of the selector. Any other one stays in the region (a following
            // `:hover` attaches to it), unless an earlier variant already left pseudo-elements after the region: then it
            // follows them (appearance order).
            $asMarker = $pseudo !== '' && ($jumpable || strpos($sel, "\x02\x03") !== false);
            $mark = $asMarker ? "\x03" . $pseudo . "\x04" : '';
            $format = $asMarker || $pseudo === '' ? $fmt : $full;
            // Pseudo-elements keep application order (inner variant first): append after existing markers.
            $n->selector = preg_replace_callback(
                '/\x01(.*?)\x02((?:\x03.*?\x04)*)/s',
                static fn(array $m) => "\x01" . self::compose($format, $m[1]) . "\x02" . $m[2] . $mark,
                $sel,
            );
            if ($addContent) {
                $has = false;
                foreach ($n->nodes as $d) {
                    if ($d instanceof Decl && $d->prop === 'content') {
                        $has = true;
                        break;
                    }
                }
                if (!$has) {
                    array_unshift($n->nodes, new Decl('content', 'var(--tw-content)'));
                }
            }
        } elseif ($n instanceof AtRule && $n->nodes !== null) {
            foreach ($n->nodes as $c) {
                self::mapNode($c, $full, $fmt, $pseudo, $jumpable, $addContent);
            }
        }
    }

    /**
     * Compose a variant format onto the current region. A `:merge(.group)` that is already present in
     * the region absorbs the incoming one: `peer-a:peer-b:x` => `.peer[a][b] ~ x`, not two `.peer`s.
     */
    private static function compose(string $fmt, string $inner): string
    {
        if (preg_match(self::MERGE, $fmt, $m, PREG_OFFSET_CAPTURE)) {
            $target = ':merge(' . $m[1][0] . ')';
            $pos = strpos($inner, $target);
            if ($pos !== false) {
                $after = (string) substr($fmt, $m[0][1] + strlen($m[0][0]));
                $addition = explode(' ', $after)[0];
                return substr_replace($inner, $target . $addition, $pos, strlen($target));
            }
        }
        $result = str_replace('&', $inner, $fmt);
        // Tailwind only carries the first selector of a comma-separated format forward.
        $parts = Str::splitTop($result, ',');
        return count($parts) > 1 ? trim($parts[0]) : $result;
    }

    /** Compare two descending-sorted variant order lists (Tailwind's bitmask ordering). */
    public static function compare(array $a, array $b): int
    {
        $n = min(count($a), count($b));
        for ($i = 0; $i < $n; $i++) {
            if ($a[$i] !== $b[$i]) {
                return $a[$i] <=> $b[$i];
            }
        }
        return count($a) <=> count($b);
    }
}
