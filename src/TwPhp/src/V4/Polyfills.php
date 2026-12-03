<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

/** Bit flags of `Polyfills` in `index.ts`. */
final class Polyfills
{
    public const NONE = 0;
    /** Emit fallbacks for `@property` rules */
    public const AT_PROPERTY = 1 << 0;
    /** Insert `color-mix(…)` fallbacks */
    public const COLOR_MIX = 1 << 1;
    public const ALL = self::AT_PROPERTY | self::COLOR_MIX;
}
