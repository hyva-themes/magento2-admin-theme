<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

/**
 * The source code for one or more AST nodes (port of `source-maps/source.ts`). Has identity: `src`/`dst` locations are
 * `[Source, int $start, int $end]` triples that share one instance, and `toCss` fills `code` after printing.
 * Offsets are BYTE offsets (the TypeScript uses UTF-16 units).
 */
final class Source
{
    /** @var string|null null = the output stylesheet */
    public $file;
    /** @var string */
    public $code;

    public function __construct(?string $file, string $code)
    {
        $this->file = $file;
        $this->code = $code;
    }
}
