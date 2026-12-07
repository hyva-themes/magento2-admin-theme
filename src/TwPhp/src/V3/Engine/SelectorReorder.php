<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Engine;

use Hyva\TwPhp\Util\Str;
use Hyva\TwPhp\Util\V8Sort;

/**
 * Port of the "simple selector" handling in Tailwind's finalizeSelector(): when the candidate class sits in a
 * compound selector with other nodes (e.g. `.foo.bar.baz`), the variant's nodes are inserted at the start of that
 * compound and the compound is re-sorted with Tailwind's (V8 sort) comparator.
 */
final class SelectorReorder
{
    /** Applies the reordering to every region (\x01 … \x02) of a selector list. */
    public static function apply(string $selector): string
    {
        if (strpos($selector, "\x01") === false) {
            return $selector;
        }
        $out = [];
        foreach (Str::splitTop($selector, ',') as $part) {
            // the blank in front of a selector of a list belongs to its first node and moves with it (see scopeRewrite)
            $out[] = self::part(trim($part), (string) substr($part, 0, strlen($part) - strlen(ltrim($part))));
        }
        return implode(', ', $out);
    }

    private static function part(string $p, string $lead = ''): string
    {
        $guard = 0;
        $from = 0;
        while ($guard++ < 16 && ($i = strpos($p, "\x01", $from)) !== false) {
            $j = strpos($p, "\x02", $i);
            if ($j === false) {
                break;
            }
            [$ss, $se] = self::scope($p, $i, $j);
            $scope = substr($p, $ss, $se - $ss);
            $ri = $i - $ss;
            $rj = $j - $ss;
            $new = self::scopeRewrite($scope, $ri, $rj, $ss === 0 ? $lead : '');
            $lead = '';
            $p = substr($p, 0, $ss) . $new . substr($p, $se);
            // continue after the (possibly moved) region; markers are removed by Variant::clean(), keep them in place here
            $next = strpos($p, "\x02", $ss);
            $from = $next === false ? strlen($p) : $next + 1;
        }
        return $p;
    }

    /** @return array{0:int,1:int} the innermost selector (between parens/commas) containing the region */
    private static function scope(string $p, int $i, int $j): array
    {
        $depth = 0;
        $start = 0;
        for ($k = $i - 1; $k >= 0; $k--) {
            $c = $p[$k];
            if ($k > 0 && $p[$k - 1] === '\\') {
                continue;
            }
            if ($c === ')' || $c === ']') {
                $depth++;
            } elseif ($c === '(' || $c === '[') {
                if ($depth === 0) {
                    $start = $k + 1;
                    break;
                }
                $depth--;
            } elseif ($c === ',' && $depth === 0) {
                $start = $k + 1;
                break;
            }
        }
        $depth = 0;
        $end = strlen($p);
        for ($k = $j + 1, $n = strlen($p); $k < $n; $k++) {
            $c = $p[$k];
            if ($c === '\\') {
                $k++;
                continue;
            }
            if ($c === '(' || $c === '[') {
                $depth++;
            } elseif ($c === ')' || $c === ']') {
                if ($depth === 0) {
                    $end = $k;
                    break;
                }
                $depth--;
            } elseif ($c === ',' && $depth === 0) {
                $end = $k;
                break;
            }
        }
        return [$start, $end];
    }

    private static function scopeRewrite(string $scope, int $ri, int $rj, string $lead = ''): string
    {
        $pre = substr($scope, 0, $ri);
        $region = substr($scope, $ri + 1, $rj - $ri - 1);
        $post = substr($scope, $rj + 1);
        // pseudo-elements moved to the end travel with the region
        $moved = '';
        while (preg_match('/^\x03.*?\x04/s', $post, $m)) {
            $moved .= $m[0];
            $post = (string)substr($post, strlen($m[0]));
        }
        if (trim($pre) === '' && trim($post) === '') {
            return $scope; // the class is the whole selector: plain replacement
        }
        $B = Finalize::selectorNodes($pre);
        $F = Finalize::selectorNodes($region);
        $A = Finalize::selectorNodes($post);
        // simple selector of the replaced class: trailing non-combinator run of B + leading run of A
        $bStart = count($B);
        while ($bStart > 0 && $B[$bStart - 1]['t'] !== 'comb') {
            $bStart--;
        }
        $aEnd = 0;
        while ($aEnd < count($A) && $A[$aEnd]['t'] !== 'comb') {
            $aEnd++;
        }
        $Bprefix = array_slice($B, 0, $bStart);
        $Bcomp = array_slice($B, $bStart);
        $Acomp = array_slice($A, 0, $aEnd);
        $Arest = array_slice($A, $aEnd);
        if ($lead !== '' && $bStart === 0 && $B !== []) {
            // the blank in front of the selector stays with its first node, which is part of the re-sorted compound
            $Bcomp[0]['s'] = "\x06" . $Bcomp[0]['s'];
        }
        $mark = ['t' => 'comment', 's' => '', 'args' => false];
        $tail = $moved === '' ? [] : [['t' => 'moved', 's' => $moved, 'args' => false]];
        $seq = array_merge([$mark], $F, $tail, $Bcomp, $Acomp, [$mark]);
        // the sorted segment: from the start marker up to the first combinator
        $segLen = 0;
        foreach ($seq as $k => $n) {
            if ($n['t'] === 'comb') {
                break;
            }
            $segLen = $k + 1;
        }
        $segment = array_slice($seq, 0, $segLen);
        $rest = array_slice($seq, $segLen);
        $segment = self::resort($segment);
        $out = '';
        $prev = null;
        foreach (array_merge($Bprefix, $segment, $rest, $Arest) as $n) {
            if ($n['t'] === 'comment') {
                continue;
            }
            // a tag right behind a class / id / pseudo would merge with it when the string is parsed again: keep the boundary
            if ($prev !== null && $n['t'] === 'tag' && in_array($prev['t'], ['class', 'id', 'pseudo', 'tag'], true) && !$prev['args']
                && substr($prev['s'], -1) !== "\x05") {
                $out .= "\x05";
            }
            $out .= $n['s'];
            $prev = $n;
        }
        // keep the region markers around the (now leading) variant nodes so later steps still see them
        return "\x01" . '' . $out . "\x02";
    }

    /**
     * @param list<array{t:string,s:string,args:bool}> $nodes
     * @return list<array{t:string,s:string,args:bool}>
     */
    private static function resort(array $nodes): array
    {
        $idx = [];
        foreach ($nodes as $i => $n) {
            $nodes[$i]['i'] = $i;
        }
        $isPseudoEl = static fn(array $n): bool => $n['t'] === 'moved' || ($n['t'] === 'pseudo' && strncmp($n['s'], '::', 2) === 0);
        $type = static fn(array $n): string => $n['t'] === 'moved' ? 'pseudo' : $n['t'];
        $cmp = static function (array $a, array $b) use ($isPseudoEl, $type): int {
            $ta = $type($a);
            $tb = $type($b);
            if ($ta === 'tag' && $tb === 'class') {
                return -1;
            }
            if ($ta === 'class' && $tb === 'tag') {
                return 1;
            }
            if ($ta === 'class' && $tb === 'pseudo' && $isPseudoEl($b)) {
                return -1;
            }
            if ($ta === 'pseudo' && $isPseudoEl($a) && $tb === 'class') {
                return 1;
            }
            return $a['i'] - $b['i'];
        };
        return V8Sort::sort($nodes, $cmp);
    }
}
