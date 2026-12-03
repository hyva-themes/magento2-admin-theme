<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

/** Bit flags of `Features` in index.ts: what a stylesheet used. */
final class Features
{
    public const NONE = 0;
    /** `@apply` was used */
    public const AT_APPLY = 1;
    /** `@import` was used */
    public const AT_IMPORT = 2;
    /** `@plugin` or `@config` was used */
    public const JS_PLUGIN_COMPAT = 4;
    /** `theme(…)` was used */
    public const THEME_FUNCTION = 8;
    /** `@tailwind utilities` was used */
    public const UTILITIES = 16;
    /** `@variant` was used */
    public const VARIANTS = 32;
    /** `@theme` was used */
    public const AT_THEME = 64;
}
