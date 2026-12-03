<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Utils;

/** Port of `utils/brace-expansion.ts`. */
final class BraceExpansion
{
    private const NUMERICAL_RANGE = '/^(-?\d+)\.\.(-?\d+)(?:\.\.(-?\d+))?$/D';

    /** @return list<string> */
    public static function expand(string $pattern): array
    {
        $index = strpos($pattern, '{');
        if ($index === false) {
            return [$pattern];
        }

        $result = [];
        $pre = substr($pattern, 0, $index);
        $rest = (string) substr($pattern, $index);

        // Find the matching closing brace
        $depth = 0;
        $last = strrpos($rest, '}');
        $endIndex = $last === false ? -1 : $last;
        $restLen = strlen($rest);
        for ($i = 0; $i < $restLen; $i++) {
            $char = $rest[$i];
            if ($char === '{') {
                $depth++;
            } elseif ($char === '}') {
                $depth--;
                if ($depth === 0) {
                    $endIndex = $i;
                    break;
                }
            }
        }

        if ($endIndex === -1) {
            throw new \Hyva\TwPhp\V4\Error("The pattern `{$pattern}` is not balanced.");
        }

        $inside = JsString::slice($rest, 1, $endIndex);
        $post = JsString::slice($rest, $endIndex + 1);

        if (self::isSequence($inside)) {
            $parts = self::expandSequence($inside);
        } else {
            $parts = Segment::segment($inside, ',');
        }

        $flat = [];
        foreach ($parts as $part) {
            foreach (self::expand($part) as $p) {
                $flat[] = $p;
            }
        }
        $parts = $flat;

        $expandedTail = self::expand($post);

        foreach ($expandedTail as $tail) {
            foreach ($parts as $part) {
                $result[] = $pre . $part . $tail;
            }
        }

        return $result;
    }

    private static function isSequence(string $str): bool
    {
        return preg_match(self::NUMERICAL_RANGE, $str) === 1;
    }

    /** @return list<string> */
    private static function expandSequence(string $seq): array
    {
        if (!preg_match(self::NUMERICAL_RANGE, $seq, $m)) {
            return [$seq];
        }
        $step = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : null;
        $result = [];

        $startNum = (int) $m[1];
        $endNum = (int) $m[2];

        if ($step === null) {
            $step = $startNum <= $endNum ? 1 : -1;
        }
        if ($step === 0) {
            throw new \Hyva\TwPhp\V4\Error('Step cannot be zero in sequence expansion.');
        }

        $increasing = $startNum < $endNum;
        if ($increasing && $step < 0) {
            $step = -$step;
        }
        if (!$increasing && $step > 0) {
            $step = -$step;
        }

        for ($i = $startNum; $increasing ? $i <= $endNum : $i >= $endNum; $i += $step) {
            $result[] = (string) $i;
        }

        return $result;
    }
}
