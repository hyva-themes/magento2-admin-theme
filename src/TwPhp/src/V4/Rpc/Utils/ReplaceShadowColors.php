<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Rpc\Utils;

use Hyva\TwPhp\V4\Utils\ReplaceShadowColors as Impl;

/** Test-harness adapter: the JS replacement callback is applied by the shim to markers `\x01TW<hex color>\x02`. */
final class ReplaceShadowColors
{
    public static function replaceShadowColors(string $input): string
    {
        return Impl::replaceShadowColors($input, static function (string $color): string {
            return "\x01TW" . bin2hex($color) . "\x02";
        });
    }
}
