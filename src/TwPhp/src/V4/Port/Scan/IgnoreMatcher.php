<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Port\Scan;

interface IgnoreMatcher
{
    public const NONE = 0;
    public const IGNORE = 1;
    public const WHITELIST = 2;

    public function root(): string;

    public function matched(string $path, bool $isDir): int;
}
