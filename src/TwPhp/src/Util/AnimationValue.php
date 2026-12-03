<?php

declare(strict_types=1);

namespace Hyva\TwPhp\Util;

/** Port of Tailwind's parseAnimationValue(): splits an `animation` value into its parts. */
final class AnimationValue
{
    private const DIRECTIONS = ['normal', 'reverse', 'alternate', 'alternate-reverse'];
    private const PLAY_STATES = ['running', 'paused'];
    private const FILL_MODES = ['none', 'forwards', 'backwards', 'both'];
    private const TIMINGS = ['linear', 'ease', 'ease-in', 'ease-out', 'ease-in-out', 'step-start', 'step-end'];
    private const TIMING_FNS = ['cubic-bezier', 'steps'];

    /**
     * @return list<array{value:string,direction?:string,playState?:string,fillMode?:string,iterationCount?:string,timingFunction?:string,duration?:string,delay?:string,name?:string,unknown?:list<string>}>
     */
    public static function parse(string $input): array
    {
        $out = [];
        foreach (preg_split('/,(?![^(]*\))/', $input) as $animation) {
            $value = trim($animation);
            $result = ['value' => $value];
            $seen = [];
            foreach (preg_split('/ +(?![^(]*\))/', $value) as $part) {
                if (!isset($seen['d']) && in_array($part, self::DIRECTIONS, true)) {
                    $result['direction'] = $part;
                    $seen['d'] = true;
                } elseif (!isset($seen['p']) && in_array($part, self::PLAY_STATES, true)) {
                    $result['playState'] = $part;
                    $seen['p'] = true;
                } elseif (!isset($seen['f']) && in_array($part, self::FILL_MODES, true)) {
                    $result['fillMode'] = $part;
                    $seen['f'] = true;
                } elseif (!isset($seen['i']) && ($part === 'infinite' || preg_match('/^(\d+)$/', $part))) {
                    $result['iterationCount'] = $part;
                    $seen['i'] = true;
                } elseif (!isset($seen['t']) && in_array($part, self::TIMINGS, true)) {
                    $result['timingFunction'] = $part;
                    $seen['t'] = true;
                } elseif (!isset($seen['t']) && self::isTimingFn($part)) {
                    $result['timingFunction'] = $part;
                    $seen['t'] = true;
                } elseif (!isset($seen['du']) && preg_match('/^(-?[\d.]+m?s)$/', $part)) {
                    $result['duration'] = $part;
                    $seen['du'] = true;
                } elseif (!isset($seen['de']) && preg_match('/^(-?[\d.]+m?s)$/', $part)) {
                    $result['delay'] = $part;
                    $seen['de'] = true;
                } elseif (!isset($seen['n'])) {
                    $result['name'] = $part;
                    $seen['n'] = true;
                } else {
                    $result['unknown'][] = $part;
                }
            }
            $out[] = $result;
        }
        return $out;
    }

    private static function isTimingFn(string $part): bool
    {
        foreach (self::TIMING_FNS as $f) {
            if (strncmp($part, $f . '(', strlen($f) + 1) === 0) {
                return true;
            }
        }
        return false;
    }
}
