<?php

declare(strict_types=1);

namespace Hyva\TwPhp;

/**
 * Resource limits that keep hostile or accidental input from exhausting CPU, memory or the stack.
 * Override through the `limits` key of the config.
 */
final class Limits
{
    /** @var int longest class candidate considered (bytes) */
    public $maxCandidateLength = 512;
    /** @var int whitespace-free tokens longer than this are scanned in chunks (bytes) */
    public $maxTokenLength = 1024;
    /** @var int abort scanning after this many seconds (CompileException) */
    public $maxScanSeconds = 30;
    /** @var int content files larger than this are skipped (bytes) */
    public $maxFileSize = 10485760;
    /** @var int most content files scanned */
    public $maxFiles = 100000;
    /** @var int most distinct candidates generated */
    public $maxCandidates = 1000000;
    /** @var int largest CSS input accepted (bytes) */
    public $maxCssBytes = 5242880;
    /** @var int deepest CSS block nesting accepted */
    public $maxNesting = 64;
    /** @var int PCRE backtrack limit used while extracting candidates */
    public $pcreBacktrackLimit = 200000;

    /** @param array<string,int> $overrides */
    public static function from(array $overrides): self
    {
        $l = new self();
        foreach ($overrides as $k => $v) {
            if (property_exists($l, $k) && is_int($v) && $v > 0) {
                $l->$k = $v;
            }
        }
        return $l;
    }
}
