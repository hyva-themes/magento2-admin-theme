<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

/** Bit flags of `ThemeOptions` in theme.ts. */
final class ThemeOptions
{
    public const NONE = 0;
    public const INLINE = 1 << 0;
    public const REFERENCE = 1 << 1;
    public const DEFAULT = 1 << 2;
    public const STATIC = 1 << 3;
    public const USED = 1 << 4;
}
