<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\V4\SourceMaps\LineTable;

/**
 * CSS syntax error with source location information (`CssSyntaxError` in `css-parser.ts`). When the location is known
 * the message is prefixed with `file:line:column: `.
 */
final class CssSyntaxError extends \RuntimeException
{
    /** @var array{0:Source,1:int,2:int}|null */
    public $loc;

    /** @param array{0:Source,1:int,2:int}|null $loc `[source, start, end]` */
    public function __construct(string $message, ?array $loc = null)
    {
        if ($loc !== null) {
            $start = LineTable::createLineTable($loc[0]->code)->find($loc[1]);
            $message = $loc[0]->file . ':' . $start['line'] . ':' . ($start['column'] + 1) . ': ' . $message;
        }

        parent::__construct($message);
        $this->loc = $loc;
    }
}
