<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

/**
 * Resource caps of the Tailwind 4 engine (security audit F-03, CWE-400/CWE-770): one compile request must not be able to
 * exhaust memory or time with hostile content (class names) or hostile CSS.
 *
 * Configure through the `limits` key of the {@see Compiler} options (`['limits' => ['maxCandidates' => 20000]]`, the same
 * shape as the Tailwind 3 `limits` config key) or, equivalently, as top-level options of the same names. A value <= 0 or
 * a non-integer is ignored (the default stays); there is no "unlimited" switch.
 *
 * Defaults (all errors are a {@see \Hyva\TwPhp\CompileException}):
 *  - `maxCandidates`  50000: distinct candidates that parse as a utility or variant (junk tokens of a scan are not counted).
 *                     Tailwind 3 has 1,000,000, which Tailwind 4 cannot afford (about 9 KB and 0.1 ms per candidate and more
 *                     for stacked variants: 100,000 candidates took 16 s and 919 MB). A real theme has a few thousand.
 *  - `maxCssBytes`    5242880 (5 MiB, as Tailwind 3): the entry stylesheet and every imported stylesheet.
 *  - `maxNesting`     64 (as Tailwind 3): deepest CSS block nesting the parser accepts.
 *  - `maxSeconds`     60: wall time of one `build()` / `fromHtml()` (extraction, compile, generation, plugin calls).
 *  - `maxOutputBytes` 33554432 (32 MiB): generated rule text (selectors, properties, values) before flattening.
 *  - memory: generation stops with an error before 80% of PHP's `memory_limit` is in use (no limit when it is -1).
 */
final class EngineLimits
{
    public const DEFAULT_MAX_CANDIDATES = 50000;
    public const DEFAULT_MAX_CSS_BYTES = 5242880;
    public const DEFAULT_MAX_NESTING = 64;
    public const DEFAULT_MAX_SECONDS = 60;
    public const DEFAULT_MAX_OUTPUT_BYTES = 33554432;

    /** @var int */
    public $maxCandidates = self::DEFAULT_MAX_CANDIDATES;
    /** @var int */
    public $maxCssBytes = self::DEFAULT_MAX_CSS_BYTES;
    /** @var int */
    public $maxNesting = self::DEFAULT_MAX_NESTING;
    /** @var int */
    public $maxSeconds = self::DEFAULT_MAX_SECONDS;
    /** @var int */
    public $maxOutputBytes = self::DEFAULT_MAX_OUTPUT_BYTES;

    /** @param array<string,mixed> $options the compiler options (`limits` array and/or top-level keys) */
    public static function from(array $options): self
    {
        $l = new self();
        $sources = [$options];
        if (isset($options['limits']) && is_array($options['limits'])) {
            $sources[] = $options['limits'];
        }
        foreach ($sources as $src) {
            foreach (['maxCandidates', 'maxCssBytes', 'maxNesting', 'maxSeconds', 'maxOutputBytes'] as $k) {
                if (!isset($src[$k])) {
                    continue;
                }
                $v = $src[$k];
                // digit strings (CLI options, environment, JSON written by hand) count as numbers; anything else keeps the default
                if (is_string($v) && $v !== '' && strlen($v) <= 18 && ctype_digit($v)) {
                    $v = (int) $v;
                }
                if (is_int($v) && $v > 0) {
                    $l->$k = $v;
                }
            }
        }
        return $l;
    }
}
