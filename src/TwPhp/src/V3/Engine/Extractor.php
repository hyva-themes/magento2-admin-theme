<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Engine;

use Hyva\TwPhp\Util\Str;

/**
 * Class-candidate extractor: a faithful port of Tailwind v3.4's defaultExtractor
 * (same regular expressions, per-line extraction, balanced-bracket clipping, `.` sub-classes).
 */
final class Extractor
{
    /** @var list<string> */
    private array $patterns;

    /** @var \Hyva\TwPhp\Limits */
    private $limits;

    public function __construct(string $separator = ':', string $prefix = '', ?\Hyva\TwPhp\Limits $limits = null)
    {
        $this->patterns = self::build($separator, $prefix);
        $this->limits = $limits ?? new \Hyva\TwPhp\Limits();
    }

    /** @return list<string> */
    private static function build(string $separator, string $prefix): array
    {
        $sep = preg_quote($separator, '~');
        $pre = $prefix !== '' ? '(?:-?' . preg_quote($prefix, '~') . ')?' : '';

        // Arbitrary values, with and without `:` allowed in the value
        $arbWith = static fn(string $last): string => '(?:'
            . "-(?:\\w+-)*\\['[^\\s]+'\\]"
            . '|-(?:\\w+-)*\\["[^\\s]+"\\]'
            . '|-(?:\\w+-)*\\[`[^\\s]+`\\]'
            . '|-(?:\\w+-)*\\[(?:[^\\s\\[\\]]+\\[[^\\s\\[\\]]+\\])*' . $last . '\\]'
            . ')';
        $notFollowed = '(?![{(\\[]\\])';

        $utility = '(?:'
            // Arbitrary properties (without square brackets)
            . "\\[[^\\s:'\"`]+:[^\\s\\[\\]]+\\]"
            // Arbitrary properties with balanced square brackets
            . "|\\[[^\\s:'\"`\\]]+:[^\\s]+?\\[[^\\s]+\\][^\\s]+?\\]"
            // Utilities
            . '|(?:-?(?:\\w+)|@(?:\\w+))'
            . '(?:'
            . '(?:' . $arbWith('[^\\s:\\[\\]]+') . $notFollowed . "(?:\\/[^\\s'\"`\\\\><$]*)?)"
            . '|(?:' . $arbWith('[^\\s\\[\\]]+') . $notFollowed . "(?:\\/[^\\s'\"`\\\\$]*)?)"
            . "|[-\\/][^\\s'\"`\\\\$={><]*"
            . ')?'
            . ')';

        $v1 = '(?:'
            . "@\\[[^\\s\"'`]+\\](?:\\/[^\\s\"'`]+)?" . $sep
            . "|(?:[^\\s\"'`\\[\\\\]+-)?\\[[^\\s\"'`]+\\]\\/[\\w_-]+" . $sep
            . "|(?:[^\\s\"'`\\[\\\\]+-)?\\[[^\\s\"'`]+\\]" . $sep
            . "|[^\\s\"'`\\[\\\\]+" . $sep
            . ')';
        $v2 = '(?:'
            . "(?:[^\\s\"'`\\[\\\\]+-)?\\[[^\\s`]+\\]\\/[\\w_-]+" . $sep
            . "|(?:[^\\s\"'`\\[\\\\]+-)?\\[[^\\s`]+\\]" . $sep
            . "|[^\\s`\\[\\\\]+" . $sep
            . ')';

        $patterns = [];
        foreach ([$v1, $v2] as $v) {
            // An atomic group is how PCRE spells the lookahead-plus-backreference trick the JS source uses.
            $patterns[] = '~(?>(?:' . $v . ')+)?!?' . $pre . $utility . '~';
        }
        // Inner matches
        $patterns[] = "~[^<>\"'`\\s.(){}\\[\\]#=%$][^<>\"'`\\s(){}\\[\\]#=%$]*[^<>\"'`\\s.(){}\\[\\]#=%:$]~";
        return $patterns;
    }

    /**
     * @return list<string> unique candidates found in $content
     */
    public function extract(string $content): array
    {
        $out = [];
        $seen = [];
        $deadline = microtime(true) + $this->limits->maxScanSeconds;
        $count = 0;
        $prev = ini_get('pcre.backtrack_limit');
        ini_set('pcre.backtrack_limit', (string)$this->limits->pcreBacktrackLimit);
        try {
            // No candidate can contain whitespace, so running the regular expressions per token gives
            // exactly the same result as per line while bounding every run by the token's length and
            // letting identical tokens be skipped across the whole file.
            foreach (preg_split('/\s+/', $content, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
                if (isset($seen[$token])) {
                    continue;
                }
                $seen[$token] = true;
                if ((++$count & 255) === 0 && microtime(true) > $deadline) {
                    throw new \Hyva\TwPhp\CompileException('Scanning exceeded the time budget (limits.maxScanSeconds).');
                }
                foreach ($this->chunks($token) as $chunk) {
                    foreach ($this->line($chunk) as $c) {
                        $out[$c] = true;
                    }
                }
            }
        } finally {
            ini_set('pcre.backtrack_limit', (string)$prev);
        }
        return array_map('strval', array_keys($out));
    }

    /**
     * Overlong tokens (minified bundles, base64, hostile input) are cut at quote/separator boundaries into
     * bounded chunks; a candidate longer than the limit is discarded later anyway.
     *
     * @return list<string>
     */
    private function chunks(string $token): array
    {
        $max = $this->limits->maxTokenLength;
        if (strlen($token) <= $max) {
            return [$token];
        }
        $out = [];
        while (strlen($token) > $max) {
            $head = substr($token, 0, $max);
            $cut = max((int)strrpos($head, '"'), (int)strrpos($head, "'"), (int)strrpos($head, '`'));
            if ($cut < $max / 2) {
                $cut = max((int)strrpos($head, ','), (int)strrpos($head, ';'));
            }
            if ($cut < $max / 2) {
                $cut = $max;
            }
            $out[] = (string) substr($token, 0, $cut);
            $token = (string) substr($token, $cut);
        }
        if ($token !== '') {
            $out[] = $token;
        }
        return $out;
    }

    /** @return list<string> */
    private function line(string $line): array
    {
        $results = [];
        foreach ($this->patterns as $re) {
            if (preg_match_all($re, $line, $m) === false || preg_last_error() !== PREG_NO_ERROR) {
                continue; // backtrack/JIT limit hit: skip this pattern for this line instead of failing
            }
            foreach ($m[0] as $r) {
                $results[] = self::clip($r);
            }
        }
        // Sub-classes from languages like Slim/Pug (`div.flex.px-5`): split on top-level dots.
        $extra = [];
        foreach ($results as $result) {
            if (strpos($result, '.') === false) {
                continue;
            }
            $segments = Str::splitTop($result, '.');
            $n = count($segments);
            for ($idx = 0; $idx < $n; $idx++) {
                $segment = $segments[$idx];
                if ($idx >= $n - 1) {
                    $extra[] = $segment;
                    continue;
                }
                // `px-1` followed by `5` means the real candidate was `px-1.5`, which is already captured.
                if (self::isNumber($segments[$idx + 1])) {
                    $idx++;
                } else {
                    $extra[] = $segment;
                }
            }
        }
        $all = array_merge($results, $extra);
        return array_values(array_filter($all, static fn(string $s) => $s !== '' && $s !== '!*'));
    }

    private static function isNumber(string $s): bool
    {
        $t = trim($s);
        return $t === '' || (bool)preg_match('/^[+-]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?$/i', $t);
    }

    /** Clip arbitrary-value candidates at the point where their brackets/quotes balance out. */
    private static function clip(string $input): string
    {
        if (strpos($input, '-[') === false) {
            return $input;
        }
        $depth = 0;
        $open = [];
        if (!preg_match_all('/([\[\]\'"`])([^\[\]\'"`])?/', $input, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return $input;
        }
        $events = [];
        foreach ($matches as $m) {
            $events[] = [$m[1][0], $m[1][1]];
            if (isset($m[2]) && $m[2][1] >= 0 && $m[2][0] !== '') {
                $events[] = [$m[2][0], $m[2][1]];
            }
        }
        foreach ($events as [$char, $index]) {
            $inString = $open === [] ? null : $open[count($open) - 1];
            if ($char === $inString) {
                array_pop($open);
            } elseif ($char === "'" || $char === '"' || $char === '`') {
                $open[] = $char;
            }
            if ($inString !== null) {
                continue;
            }
            if ($char === '[') {
                $depth++;
                continue;
            }
            if ($char === ']') {
                $depth--;
                continue;
            }
            if ($depth < 0) {
                return (string) substr($input, 0, $index - 1);
            }
            if ($depth === 0 && !preg_match('/^[^"\'`\s<>\]]$/', $char)) {
                return (string) substr($input, 0, $index);
            }
        }
        return $input;
    }
}
