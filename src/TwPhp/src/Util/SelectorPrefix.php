<?php

declare(strict_types=1);

namespace Hyva\TwPhp\Util;

use InvalidArgumentException;
use Hyva\TwPhp\V3\Css\SelNode;
use Hyva\TwPhp\V3\Css\Selector;

/** Port of Tailwind's prefixSelector(): prefixes every class in a selector (or variant format). */
final class SelectorPrefix
{
    public static function apply(string $selector, string $prefix, bool $prependNegative = false): string
    {
        if ($prefix === '' || strpos($selector, '.') === false || $selector[0] === '@') {
            return $selector;
        }
        try {
            $list = Selector::parse($selector);
        } catch (InvalidArgumentException $e) {
            return $selector;
        }
        Selector::walkClasses($list, static function (SelNode $c) use ($prefix, $prependNegative): void {
            // with $prependNegative `-foo` becomes `-prefixfoo` instead of `prefix-foo`
            $c->value = $prependNegative && strncmp($c->value, '-', 1) === 0 ? '-' . $prefix . substr($c->value, 1) : $prefix . $c->value;
            $c->raw = '.' . Str::escapeClass($c->value);
        });
        return Selector::stringify($list);
    }
}
