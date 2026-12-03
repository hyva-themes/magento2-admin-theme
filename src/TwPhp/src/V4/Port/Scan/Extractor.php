<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Port\Scan;

/**
 * Port of Tailwind CSS v4.3 `crates/oxide/src/extractor` (the candidate state machines).
 *
 * The Rust machines operate on a `Cursor` (pos/prev/curr/next). Here the input is a string padded with NUL bytes (so
 * `get(i).unwrap_or(0)` needs no check) and a machine is a method `m(int $p)` that starts with the cursor at `$p`,
 * leaves the final cursor position in `$this->p` and returns whether it was `Done` (the span of a machine always
 * starts at the entry position `$p`, and ends at `$this->p` for the leaf machines).
 *
 * Speed: the per-character loops of the Rust code are replaced by `strspn`/`strcspn` jumps over runs of characters
 * that cannot change the machine state; the observable result (spans and final cursor positions) is identical.
 */
final class Extractor
{
    private const LETTERS = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    private const DIGITS = '0123456789';
    private const WORD = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ_';
    private const ALNUM = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    /** characters at which the candidate machine may do something (everything else just resets and advances) */
    private const ALIVE = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789*@![-<';
    /** is_valid_before_boundary: whitespace, quotes, NUL, `.`, `}`, `>` */
    private const BEFORE_MASK = "\t\n\x0c\r \"'`\0.}>";
    private const WS = "\t\n\x0c\r ";
    /** named variant: characters that are always consumed */
    private const VARIANT_RUN = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789*';
    private const MOD_RUN = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789-_.';
    /** arbitrary value / property / variable loops: characters that need individual handling */
    private const ARB_STOP = "\\()[]{}\"'`\t\n\x0c\r \$";
    private const ARB_STOP_PROP = "\\()[]{}\"'`\t\n\x0c\r \$:/!";
    private const ARB_STOP_VAR = "\\()[]{}\"'`\t\n\x0c\r \$:";

    /** @var array<string,int> byte classes shared by the named utility / variant machines */
    private static $K;
    /** @var array<string,bool> */
    private static $AFTER;
    /** @var array<string,bool> characters after a run of letters at which both variant and utility machine fail */
    private static $DEAD_AFTER_WORD;
    /** @var array<string,bool> characters after `word-` at which both machines fail at the dash */
    private static $DASH_DEAD;
    /** @var array<string,bool> characters after `*` at which the variant machine fails */
    private static $VARIANT_DEAD;
    /** @var array<string,bool> */
    private static $BEFORE;
    /** @var string css identifier bytes plus `-` */
    private static $CSSRUN;

    /** @var string input line padded with NUL bytes */
    private $s = '';
    /** @var int */
    private $len = 0;
    /** @var int final cursor position of the last machine call */
    private $p = 0;
    /** @var int span end of the last candidate() Done */
    private $ce = 0;
    /** @var int cached position of the first before-boundary at or after an earlier position */
    private $nb = -1;
    /** @var int position the cached boundary was searched from */
    private $nbFrom = 0;
    /** @var array<string,list<string>> candidate lists of lines seen before (short lines only) */
    private $memo = [];
    /** @var int */
    private $memoCount = 0;

    /** @var array<int,int> reset position => (result + 1) << 32 | end position of candidate() (see candidate()) */
    private $memoP = [];
    /** @var array<int,int> reset position => span end of candidate() */
    private $memoCe = [];
    /** @var list<int> reset positions visited by the running candidate() call */
    private $memoRec = [];
    /** @var int */
    private $memoSize = 0;
    /**
     * Pending-variant memo (SEC-01, CWE-400/CWE-1333): positions `q` reached with a pending variant that ended at `q - 1`
     * (a variant chain such as `a:b:c:` or `[a:b]:[a:b]:`). From such a state the outcome depends only on `q`, except that a
     * span that is returned starts at the chain's `$startPos`.
     * `memoQ[q]` = (result + 1) << 32 | final position, `memoQe[q]` = span end: outcomes that do not depend on `$startPos`
     * (a reset happened after `q`, or no span was found);
     * `memoQr[q]` = [span end, final position]: the chain ran into a utility ending at span end; the caller still has to
     * check the character before its own `$startPos` (BEFORE) - the character after the span (AFTER) is checked when recording.
     *
     * @var array<int,int>
     */
    private $memoQ = [];
    /** @var array<int,int> */
    private $memoQe = [];
    /** @var array<int,array{0:int,1:int}> */
    private $memoQr = [];
    /** @var list<int> pending positions of the running call since its last reset (outcome relative to `$startPos`) */
    private $segRec = [];
    /** @var list<int> pending positions of the running call that were followed by a reset (outcome absolute) */
    private $absRec = [];
    /** @var int span end of a utility the pending chain ran into on the final return of the last call, or -1 */
    private $relCe = -1;
    /** @var int final cursor of that return */
    private $relP = 0;
    /** @var bool whether the last call's outcome was derived from the pending chain only (depends on `$startPos`) */
    private $relOutcome = false;
    /** @var float|null absolute microtime() the extraction must be finished by (null = none) */
    public $deadline;
    /** @var int */
    private $ticks = 0;
    /** Bound of the reset memo per line (two ints per entry). */
    private const RESET_MEMO_MAX = 1000000;

    private const MEMO_MAX_LINES = 60000;
    private const MEMO_MAX_LINE_BYTES = 400;

    public function __construct()
    {
        if (self::$K === null) {
            self::init();
        }
    }

    private static function init(): void
    {
        $k = [];
        $before = [];
        $after = [];
        for ($c = 0; $c < 256; $c++) {
            $ch = chr($c);
            $k[$ch] = 0;
            $before[$ch] = false;
            $after[$ch] = false;
        }
        for ($c = 97; $c <= 122; $c++) {
            $k[chr($c)] = 1; // lower
        }
        for ($c = 65; $c <= 90; $c++) {
            $k[chr($c)] = 2; // upper
        }
        for ($c = 48; $c <= 57; $c++) {
            $k[chr($c)] = 9; // digit
        }
        $k['@'] = 3;
        $k[':'] = 4;
        $k['-'] = 5;
        $k['.'] = 6;
        $k["\0"] = 7;
        $k['!'] = 8;
        $k['['] = 10;
        $k[']'] = 11;
        $k['('] = 12;
        $k['%'] = 13;
        $k['"'] = 14;
        $k["'"] = 14;
        $k['`'] = 14;
        $k['/'] = 15;
        $k['_'] = 16;
        foreach ([32, 9, 10, 13, 12] as $c) {
            $k[chr($c)] = 17; // whitespace
        }
        $k['*'] = 18;
        self::$K = $k;

        foreach ([32, 9, 10, 13, 12, 34, 39, 96, 0] as $c) {
            $before[chr($c)] = true;
            $after[chr($c)] = true;
        }
        foreach ([46, 125, 62] as $c) { // . } >
            $before[chr($c)] = true;
        }
        foreach ([93, 123, 61, 92, 60] as $c) { // ] { = \ <
            $after[chr($c)] = true;
        }
        self::$BEFORE = $before;
        self::$AFTER = $after;
        $dead = [];
        for ($c = 0; $c < 256; $c++) {
            $ch = chr($c);
            $dead[$ch] = !$after[$ch] && strpos(self::ALNUM . '*-_[/:!', $ch) === false;
        }
        self::$DEAD_AFTER_WORD = $dead;
        $dd = [];
        $vd = [];
        for ($c = 0; $c < 256; $c++) {
            $ch = chr($c);
            $dd[$ch] = strpos(self::ALNUM . '[(-_', $ch) === false;
            $vd[$ch] = strpos(self::ALNUM . '*-[_/:.', $ch) === false;
        }
        self::$DASH_DEAD = $dd;
        self::$VARIANT_DEAD = $vd;

        $id = self::LETTERS . self::DIGITS . '_';
        for ($c = 128; $c <= 255; $c++) {
            $id .= chr($c);
        }
        self::$CSSRUN = $id . '-';
    }

    /**
     * Candidates (and CSS variables) of a source file's content, after the per-extension pre-processing.
     *
     * @param float|null $deadline absolute microtime() the extraction must be finished by (a CompileException afterwards)
     * @return list<string> unique, unordered
     */
    public static function extract(string $content, string $extension = '', ?float $deadline = null): array
    {
        return self::extractProcessed(PreProcessors::process($content, $extension), $deadline);
    }

    /**
     * @return list<string>
     */
    public static function extractProcessed(string $content, ?float $deadline = null): array
    {
        $x = new self();
        $x->deadline = $deadline;
        $out = [];
        $x->runContent($content, $out);

        return array_map('strval', array_keys($out));
    }

    /**
     * Same as extract() for many files with one extractor: repeated lines are only extracted once.
     *
     * @return list<string>
     */
    public function extractFile(string $content, string $extension = ''): array
    {
        $out = [];
        $this->runContent(PreProcessors::process($content, $extension), $out);

        return array_map('strval', array_keys($out));
    }

    /**
     * @param array<string|int,bool> $out
     */
    private function runContent(string $content, array &$out): void
    {
        $memo = &$this->memo;
        $pos = 0;
        $n = strlen($content);
        while ($pos < $n) {
            $e = strpos($content, "\n", $pos);
            if ($e === false) {
                $e = $n;
            }
            $l = $e - $pos;
            if ($l > 0) {
                $line = $l === $n ? $content : substr($content, $pos, $l);
                if ($l <= self::MEMO_MAX_LINE_BYTES) {
                    if (isset($memo[$line])) {
                        foreach ($memo[$line] as $c) {
                            $out[$c] = true;
                        }
                    } else {
                        $local = [];
                        $this->run($line, $local);
                        if ($this->memoCount < self::MEMO_MAX_LINES) {
                            $this->memoCount++;
                            $memo[$line] = array_keys($local);
                        }
                        foreach ($local as $c => $_) {
                            $out[$c] = true;
                        }
                    }
                } else {
                    $this->run($line, $out);
                }
            }
            $pos = $e + 1;
        }
    }

    /**
     * Port of `extract_variables_from_css`: the `--x` of every `var(--x`.
     *
     * @return list<string>
     */
    public static function extractCssVariables(string $content): array
    {
        $x = new self();
        $out = [];
        foreach (explode("\n", $content) as $line) {
            if ($line === '') {
                continue;
            }
            $x->load($line);
            $len = $x->len;
            $p = 0;
            while ($p <= $len && ($i = strpos($line, '--', $p)) !== false) {
                $ok = $x->cssVar($i);
                $p = $x->p + 1;
                if ($ok && $i >= 4 && substr($line, $i - 4, 4) === 'var(') {
                    $out[substr($line, $i, $x->p - $i + 1)] = true;
                }
            }
        }

        return array_map('strval', array_keys($out));
    }

    /** Used by the pre-processors: an extractor loaded with a whole content, to probe `isVariant()`. */
    public static function variantAt(string $content): self
    {
        $x = new self();
        $x->load($content);

        return $x;
    }

    public function isVariant(int $p): bool
    {
        return $this->variant($p);
    }

    private function load(string $line): void
    {
        $this->s = $line . "\0\0\0\0\0\0\0\0";
        $this->len = strlen($line);
        $this->nb = -1;
        $this->memoP = [];
        $this->memoCe = [];
        $this->memoQ = [];
        $this->memoQe = [];
        $this->memoQr = [];
        $this->memoSize = 0;
        $this->checkDeadline();
    }

    /** @throws \Hyva\TwPhp\CompileException when the wall-time budget of the extraction is used up */
    private function checkDeadline(): void
    {
        if ($this->deadline !== null && microtime(true) > $this->deadline) {
            throw new \Hyva\TwPhp\CompileException('Extracting candidates exceeded the time budget (limits.maxSeconds).');
        }
    }

    /**
     * @param array<string|int,bool> $out
     */
    private function run(string $line, array &$out): void
    {
        $this->load($line);
        $len = $this->len;
        $s = $this->s;

        // CSS variables
        if (strpos($line, '--') !== false) {
            $p = 0;
            while ($p <= $len && ($i = strpos($line, '--', $p)) !== false) {
                if ($this->cssVar($i)) {
                    $out[substr($line, $i, $this->p - $i + 1)] = true;
                }
                $p = $this->p + 1;
            }
        }

        // Candidates
        $spans = [];
        $hasBracket = strpos($line, '[') !== false;
        $p = 0;
        while ($p < $len) {
            // whitespace is skipped without calling the machine
            $skip = strspn($s, self::WS, $p);
            if ($skip > 0) {
                $p += $skip;
                if ($p >= $len) {
                    break;
                }
            }
            $before = $p;
            if ((++$this->ticks & 255) === 0) {
                $this->checkDeadline();
            }
            $start = $this->candidate($p);
            $fp = $this->p;
            if ($start >= 0) {
                $spans[] = ($start << 32) | (0xFFFFFFFF - $this->ce);
                if ($hasBracket) {
                    $this->subCandidates($before, $start, $spans);
                }
            } elseif ($hasBracket) {
                $this->subCandidates($before, min($fp, $len), $spans);
            }
            $p = $fp + 1;
        }

        if ($spans) {
            if (count($spans) > 1) {
                sort($spans);
            }
            $maxEnd = -1;
            foreach ($spans as $k) {
                $end = 0xFFFFFFFF - ($k & 0xFFFFFFFF);
                if ($end > $maxEnd) {
                    $out[substr($line, $k >> 32, $end - ($k >> 32) + 1)] = true;
                    $maxEnd = $end;
                }
            }
        }
    }

    /**
     * @param list<int> $spans
     */
    private function subCandidates(int $from, int $to, array &$spans): void
    {
        $s = $this->s;
        $i = $from;
        // SECURITY (CWE-1333/CWE-400): `candidate($p)` is a pure function of the line and `$p`, so the chain of positions
        // that starts after one `[` continues exactly like the chain of an earlier `[` once it reaches a position that
        // chain already visited (same `$to`). Stopping there only skips duplicate spans (which the caller drops anyway)
        // and turns the walk over a run of `[` (`[[[[…`, `@[@[…`, `!-[…`: one hostile line of 20 KB took 30 s) from
        // quadratic into linear time. Results are unchanged.
        $visited = [];
        while ($i < $to && ($i = strpos($s, '[', $i)) !== false && $i < $to) {
            $p = $i + 1;
            while ($p < $to) {
                if (isset($visited[$p])) {
                    break;
                }
                $visited[$p] = true;
                if ((++$this->ticks & 255) === 0) {
                    $this->checkDeadline();
                }
                $start = $this->candidate($p);
                if ($start >= 0) {
                    $spans[] = ($start << 32) | (0xFFFFFFFF - $this->ce);
                }
                $p = $this->p + 1;
            }
            $i++;
        }
    }

    // ------------------------------------------------------------------------------------------------------------
    // candidate_machine.rs. Returns the span start (end in $this->ce) or -1 for Idle.

    private function candidate(int $p): int
    {
        // SECURITY (CWE-1333/CWE-400): the machine below is in a "reset" state (no pending variant, `$lve === -1`) at the top
        // of many loop iterations, and from such a state at position `q` it computes exactly what `candidate(q)` computes.
        // Remembering the outcome for every reset position of a call (per line, bounded) makes later calls that start at
        // or pass through such a position return at once. Without it, a line of unbalanced brackets or quotes (`[[[[…`,
        // `a-['a-['…`) makes every bracket rescan the rest of the line: 16 KB took 35 s. Results are unchanged.
        $this->memoRec = [];
        $this->segRec = [];
        $this->absRec = [];
        $this->relOutcome = false;
        $this->relCe = -1;
        $r = $this->candidateScan($p);
        if (($this->memoRec !== [] || $this->segRec !== [] || $this->absRec !== []) && $this->memoSize < self::RESET_MEMO_MAX) {
            $packed = ($r + 1) << 32 | $this->p;
            foreach ($this->memoRec as $q) {
                $this->memoP[$q] = $packed;
                $this->memoCe[$q] = $this->ce;
            }
            // pending positions followed by a reset: the outcome is the absolute outcome of the call
            foreach ($this->absRec as $q) {
                $this->memoQ[$q] = $packed;
                $this->memoQe[$q] = $this->ce;
            }
            // pending positions of the final chain: relative to the start of the chain when it ended in a span, else absolute
            foreach ($this->segRec as $q) {
                if ($this->relOutcome && $this->relCe >= 0) {
                    $this->memoQr[$q] = [$this->relCe, $this->p];
                } else {
                    $this->memoQ[$q] = $this->relOutcome ? (0 << 32 | $this->p) : $packed;
                    $this->memoQe[$q] = $this->ce;
                }
            }
            $this->memoSize += count($this->memoRec) + count($this->segRec) + count($this->absRec);
        }

        return $r;
    }

    /**
     * Records the reset positions it passes in $this->memoRec.
     *
     * @phpstan-impure
     */
    private function candidateScan(int $p): int
    {
        $s = $this->s;
        $len = $this->len;
        $K = self::$K;
        $BEFORE = self::$BEFORE;
        $AFTER = self::$AFTER;
        $D = self::$DEAD_AFTER_WORD;
        $DASHDEAD = self::$DASH_DEAD;
        $VDEAD = self::$VARIANT_DEAD;
        $startPos = 0;
        $lve = -1; // last variant end pos

        while ($p < $len) {
            if ($lve >= 0) {
                if ($lve + 1 === $p) {
                    if (isset($this->memoQ[$p])) {
                        $packed = $this->memoQ[$p];
                        $this->p = $packed & 0xFFFFFFFF;
                        $this->ce = $this->memoQe[$p];
                        $this->relOutcome = false;

                        return ($packed >> 32) - 1;
                    }
                    if (isset($this->memoQr[$p])) {
                        [$ce, $fp] = $this->memoQr[$p];
                        $this->p = $fp;
                        $this->relOutcome = true;
                        $this->relCe = $ce;
                        $before = $startPos === 0 ? "\0" : $s[$startPos - 1];
                        if (!$BEFORE[$before]) {
                            return -1;
                        }
                        $this->ce = $ce;

                        return $startPos;
                    }
                    $this->segRec[] = $p;
                    if ((++$this->ticks & 1023) === 0) {
                        $this->checkDeadline();
                    }
                }
            } else {
                if ($this->segRec !== []) {
                    // a reset after these pending positions: their outcome no longer depends on the chain's start
                    foreach ($this->segRec as $q) {
                        $this->absRec[] = $q;
                    }
                    $this->segRec = [];
                }
                if (isset($this->memoP[$p])) {
                    $packed = $this->memoP[$p];
                    $this->p = $packed & 0xFFFFFFFF;
                    $this->ce = $this->memoCe[$p];

                    return ($packed >> 32) - 1;
                }
                $this->memoRec[] = $p;
            }
            // Characters at which neither sub machine can start: reset + advance (also whitespace, `:` and quotes)
            $d = strcspn($s, self::ALIVE, $p);
            if ($d > 0) {
                if ($this->segRec !== []) {
                    // the pending chain is reset here: the outcome from its positions is that of a fresh start (absolute)
                    foreach ($this->segRec as $q) {
                        $this->absRec[] = $q;
                    }
                    $this->segRec = [];
                }
                $lve = -1;
                $p += $d;
                if ($p >= $len) {
                    $p = $len;
                    break;
                }
            }
            $c = $s[$p];
            $k = $K[$c];

            if ($k === 2 || $c === '<') {
                if ($this->nb < $p || $this->nbFrom > $p) {
                    $nb = $p + strcspn($s, self::BEFORE_MASK, $p);
                    $this->nb = $nb >= $len ? PHP_INT_MAX : $nb;
                    $this->nbFrom = $p;
                }
                if ($this->nb === PHP_INT_MAX) {
                    $this->p = $p;

                    return -1;
                }
                $lve = -1;
                $p = $this->nb + 1;
                if ($p > $len) {
                    $p = $len;
                }
                continue;
            }

            if ($k === 1 || $k === 3) {
                // Fast paths for words (`foo`, `foo_bar`, `@foo`): the run `[a-zA-Z_]+` is followed by `$t`.
                $st0 = $k === 3 ? $p + 1 : $p;
                $e = $st0 + strspn($s, self::WORD, $st0);
                if ($e > $st0) {
                    $t = $s[$e];
                    if ($k === 3 || $e - $st0 >= 2 ? $AFTER[$t] : ($K[$t] === 17 || $K[$t] === 14 || $K[$t] === 7)) {
                        // a utility (and never a variant) ending at the last character of the run
                        $up = $e - 1;
                        $p0 = $p;
                        $p = $up + 1;
                        if ($p > $len) {
                            $p = $len;
                        }
                        if ($lve >= 0) {
                            if ($lve + 1 !== $p0) {
                                $this->p = $p;

                                return -1;
                            }
                            $st = $startPos;
                        } else {
                            $st = $p0;
                        }
                        $before = $st === 0 ? "\0" : $s[$st - 1];
                        $after = $up >= $len - 1 ? "\0" : $s[$up + 1];
                        $this->p = $p;
                        if ($lve >= 0 && $AFTER[$after]) {
                            $this->relOutcome = true; // the outcome depends on `$startPos` (BEFORE), see memoQr
                            $this->relCe = $up;
                        }
                        if (!$BEFORE[$before] || !$AFTER[$after]) {
                            return -1;
                        }
                        $this->ce = $up;

                        return $st;
                    }
                    if ($s[$e - 1] !== '_' && ($D[$t] || ($t === '-' && $DASHDEAD[$s[$e + 1]]))) {
                        // both machines fail at `$t`
                        $lve = -1;
                        $p = $e + 1;
                        continue;
                    }
                }
            } elseif ($k === 9) {
                $e = $p + strspn($s, self::VARIANT_RUN, $p);
                $t = $s[$e];
                if ($t !== '-' && $t !== '_' && $t !== '[' && $t !== '/' && $t !== ':' && $t !== '.') {
                    // the variant machine fails at `$t`, the utility machine at once
                    $lve = -1;
                    $p = $e + 1;
                    continue;
                }
            } elseif ($k === 5) {
                if ($K[$s[$p + 1]] !== 1) {
                    $lve = -1;
                    $p++;
                    continue;
                }
            } elseif ($k === 18) {
                if ($VDEAD[$s[$p + 1]]) {
                    $lve = -1;
                    $p += 2;
                    continue;
                }
            }

            if ($k === 1 || $k === 18 || $k === 9 || $k === 3 || $k === 10) {
                $vd = $this->variant($p);
                $vp = $this->p;
            } else {
                $vd = false;
                $vp = $p;
            }
            if ($k === 1 || $k === 3 || $k === 5 || $k === 8 || $k === 10) {
                $ud = $this->utility($p);
                $up = $this->p;
            } else {
                $ud = false;
                $up = $p;
            }

            if ($ud) {
                if (!$vd) {
                    $p0 = $p;
                    $p = $up + 1;
                    if ($p > $len) {
                        $p = $len;
                    }
                    if ($lve >= 0) {
                        if ($lve + 1 !== $p0) {
                            $this->p = $p;

                            return -1;
                        }
                        $st = $startPos;
                    } else {
                        $st = $p0;
                    }
                    $before = $st === 0 ? "\0" : $s[$st - 1];
                    $after = $up >= $len - 1 ? "\0" : $s[$up + 1];
                    $this->p = $p;
                    if ($lve >= 0 && $AFTER[$after]) {
                        $this->relOutcome = true;
                        $this->relCe = $up;
                    }
                    if (!$BEFORE[$before] || !$AFTER[$after]) {
                        return -1;
                    }
                    $this->ce = $up;

                    return $st;
                }
                // both done
                $p0 = $p;
                $p = $vp + 1;
                if ($p > $len) {
                    $p = $len;
                }
                if ($lve >= 0) {
                    if ($lve + 1 !== $p0) {
                        $this->p = $p;

                        return -1;
                    }
                } else {
                    $after = $s[$up + 2];
                    if ($after === ' ' || $after === "\n" || $after === "\t" || $after === "\r" || $after === "\x0c" || $after === "\0") {
                        $p = $up + 2;
                        if ($p > $len) {
                            $p = $len;
                        }
                        $this->p = $p;
                        $this->ce = $up;

                        return $p0;
                    }
                    $startPos = $p0;
                }
                $lve = $vp;
            } elseif ($vd) {
                $p0 = $p;
                $p = $vp + 1;
                if ($p > $len) {
                    $p = $len;
                }
                if ($lve >= 0) {
                    if ($lve + 1 > $p0) {
                        $this->p = $p;

                        return -1;
                    }
                } else {
                    $startPos = $p0;
                }
                $lve = $vp;
            } else {
                if ($vp > $p || $up > $p) {
                    $p = max($vp, $up);
                    if ($p > $len) {
                        $p = $len;
                    }
                }
                $lve = -1;
                $p++;
            }
        }

        $this->p = $p;

        return -1;
    }

    // ------------------------------------------------------------------------------------------------------------
    // variant_machine.rs

    private function variant(int $p): bool
    {
        $s = $this->s;
        if ($s[$p] === '[') {
            if (!$this->arbValue($p)) {
                return false;
            }
            $p = $this->p;
            if ($s[$p + 1] === ':') {
                $this->p = $p + 1;

                return true;
            }

            return false;
        }

        return $this->namedVariant($p);
    }

    // named_variant_machine.rs
    private function namedVariant(int $p): bool
    {
        $s = $this->s;
        $len = $this->len;
        $K = self::$K;
        $k = $K[$s[$p]];
        if ($k === 1 || $k === 18) {
            if ($s[$p + 1] === ':') {
                $this->p = $p + 1; // ParsingEndState: curr is ':' -> done

                return true;
            }
            $p++;
        } elseif ($k === 9 || $k === 3) {
            $p++;
        } else {
            $this->p = $p;

            return false;
        }

        // ParsingState
        while ($p < $len) {
            $p += strspn($s, self::VARIANT_RUN, $p);
            if ($p >= $len) {
                break;
            }
            $c = $s[$p];
            $k = $K[$c];
            if ($k === 5) {
                $nk = $K[$s[$p + 1]];
                if ($nk === 10) {
                    $p++;
                    if (!$this->arbValue($p)) {
                        return false;
                    }

                    return $this->arbEnd($this->p);
                }
                if ($nk === 12) {
                    $p++;
                    if (!$this->arbVar($p)) {
                        return false;
                    }

                    return $this->arbEnd($this->p);
                }
                if ($nk === 5 || $nk === 16 || $nk === 1 || $nk === 2 || $nk === 9) {
                    $p++;
                    continue;
                }
                $this->p = $p;

                return false;
            }
            if ($k === 10) {
                if (!$this->arbValue($p)) {
                    return false;
                }

                return $this->arbEnd($this->p);
            }
            if ($k === 16) {
                $nk = $K[$s[$p + 1]];
                if ($nk === 5 || $nk === 16 || $nk === 1 || $nk === 2 || $nk === 9) {
                    $p++;
                    continue;
                }
                $this->p = $p;

                return false;
            }
            if ($k === 15) {
                return $this->variantModifier($p);
            }
            if ($k === 4) {
                $this->p = $p;

                return true;
            }
            if ($k === 6) {
                if ($K[$s[$p - 1]] !== 9 || $K[$s[$p + 1]] !== 9) {
                    $this->p = $p;

                    return false;
                }
                $p++;
                continue;
            }
            $this->p = $p;

            return false;
        }
        $this->p = $p > $len ? $len : $p;

        return false;
    }

    private function arbEnd(int $p): bool
    {
        $n = $this->s[$p + 1];
        if ($n === '/') {
            return $this->variantModifier($p + 1);
        }
        if ($n === ':') {
            $this->p = $p + 1;

            return true;
        }
        $this->p = $p;

        return false;
    }

    // ParsingModifierState
    private function variantModifier(int $p): bool
    {
        if (!$this->modifier($p)) {
            return false;
        }
        $p = $this->p;
        if ($this->s[$p + 1] === ':') {
            $this->p = $p + 1;

            return true;
        }

        return false;
    }

    // ------------------------------------------------------------------------------------------------------------
    // modifier_machine.rs
    private function modifier(int $p): bool
    {
        $s = $this->s;
        if ($s[$p] !== '/') {
            $this->p = $p;

            return false;
        }
        $p++;
        $c = $s[$p];
        if ($c === '[') {
            return $this->arbValue($p);
        }
        if ($c === '(') {
            return $this->arbVar($p);
        }
        $r = strspn($s, self::ALNUM, $p, 1);
        if ($r === 1 && $p < $this->len) {
            // named modifier: a run of valid characters; the last one of the run ends the modifier
            $run = strspn($s, self::MOD_RUN, $p);
            $p += $run - 1;
            if ($p >= $this->len) {
                $p = $this->len - 1;
            }
            $this->p = $p;

            return true;
        }
        $this->p = $p;

        return false;
    }

    // ------------------------------------------------------------------------------------------------------------
    // utility_machine.rs
    private function utility(int $p): bool
    {
        $s = $this->s;
        $c = $s[$p];
        $legacy = false;
        if ($c === '!') {
            $legacy = true;
            $isProp = $s[$p + 1] === '[';
            $p++;
            $ok = $isProp ? $this->arbProperty($p) : $this->namedUtility($p);
        } elseif ($c === '[') {
            $ok = $this->arbProperty($p);
        } else {
            $ok = $this->namedUtility($p);
        }
        if (!$ok) {
            return false;
        }
        $p = $this->p;
        $n = $s[$p + 1];
        if ($n === '/') {
            if (!$this->modifier($p + 1)) {
                return false;
            }
            $p = $this->p;
            $n = $s[$p + 1];
            if ($n === '/') {
                return false;
            }
            if ($n === '!') {
                $this->p = $p + 1;

                return !$legacy;
            }

            return true;
        }
        if ($n === '!') {
            $this->p = $p + 1;

            return !$legacy;
        }

        return true;
    }

    // named_utility_machine.rs
    private function namedUtility(int $p): bool
    {
        $s = $this->s;
        $len = $this->len;
        $K = self::$K;
        $AFTER = self::$AFTER;
        $k = $K[$s[$p]];
        if ($k === 1) {
            $nk = $K[$s[$p + 1]];
            if ($nk === 17 || $nk === 14 || $nk === 7) {
                $this->p = $p;

                return true;
            }
            $p++;
        } elseif ($k === 3) {
            $p++;
        } elseif ($k === 5) {
            if ($K[$s[$p + 1]] !== 1) {
                $this->p = $p;

                return false;
            }
            $p++;
        } else {
            $this->p = $p;

            return false;
        }

        while ($p < $len) {
            $c = $s[$p];
            $k = $K[$c];
            if ($k === 1 || $k === 2) {
                // a run of letters: all but the last one just advance
                $p += strspn($s, self::LETTERS, $p) - 1;
                $n = $s[$p + 1];
                if ($AFTER[$n] || $n === ':' || $n === '/' || $n === '!') {
                    $this->p = $p;

                    return true;
                }
                $p++;
            } elseif ($k === 5) {
                $nk = $K[$s[$p + 1]];
                if ($nk === 10) {
                    $p++;

                    return $this->arbValue($p);
                }
                if ($nk === 12) {
                    $p++;

                    return $this->arbVar($p);
                }
                if ($nk === 1 || $nk === 2 || $nk === 9 || $nk === 5) {
                    $p++;
                } else {
                    $this->p = $p;

                    return false;
                }
            } elseif ($k === 16) {
                $n = $s[$p + 1];
                $nk = $K[$n];
                if ($nk === 1 || $nk === 2 || $nk === 9 || $nk === 16) {
                    $p++;
                } elseif ($AFTER[$n] || $n === ':' || $n === '/' || $n === '!') {
                    $this->p = $p;

                    return true;
                } else {
                    $this->p = $p;

                    return false;
                }
            } elseif ($k === 6) {
                if ($K[$s[$p - 1]] !== 9 || $K[$s[$p + 1]] !== 9) {
                    $this->p = $p;

                    return false;
                }
                $p++;
            } elseif ($k === 9) {
                $pk = $K[$s[$p - 1]];
                if (!($pk === 5 || $pk === 16 || $pk === 6 || $pk === 9 || $pk === 1 || $pk === 2)) {
                    $this->p = $p;

                    return false;
                }
                $nk = $K[$s[$p + 1]];
                if (!($nk === 6 || $nk === 9 || $nk === 1 || $nk === 2 || $nk === 13 || $nk === 16 || $nk === 5)) {
                    $this->p = $p;

                    return true;
                }
                $p++;
            } elseif ($k === 13) {
                $this->p = $p;

                return $K[$s[$p - 1]] === 9;
            } else {
                $this->p = $p;

                return false;
            }
        }
        $this->p = $p;

        return false;
    }

    // ------------------------------------------------------------------------------------------------------------
    // arbitrary_property_machine.rs
    private function arbProperty(int $p): bool
    {
        $s = $this->s;
        $len = $this->len;
        if ($s[$p] !== '[') {
            $this->p = $p;

            return false;
        }
        $start = $p;
        $p++;
        $inValue = false;
        while ($p < $len) {
            $c = $s[$p];
            if ($c === '-') {
                if ($s[$p + 1] === '-') {
                    if (!$this->cssVar($p)) {
                        return false;
                    }
                    $p = $this->p;
                    if ($s[$p + 1] === ':') {
                        $p += 2;
                        $inValue = true;
                        break;
                    }
                    $this->p = $p;

                    return false;
                }
                $p++;
            } elseif ($c >= 'a' && $c <= 'z') {
                $p++;
            } elseif ($c === ':' && $p > $start + 1) {
                $p++;
                $inValue = true;
                break;
            } else {
                $this->p = $p;

                return false;
            }
        }
        if (!$inValue) {
            $this->p = $p;

            return false;
        }

        // ParsingValueState
        $startOfValue = $p;
        $n = 0;
        $st = [];
        while ($p < $len) {
            $p += strcspn($s, self::ARB_STOP_PROP, $p);
            if ($p >= $len) {
                $p = $len;
                break;
            }
            $c = $s[$p];
            if ($c === '\\') {
                $nx = $s[$p + 1];
                if ($nx === ' ' || $nx === "\n" || $nx === "\t" || $nx === "\r" || $nx === "\x0c") {
                    $this->p = $p;

                    return false;
                }
                $p += 2;
            } elseif ($c === '(' || $c === '[' || $c === '{') {
                if ($n >= 32) {
                    $this->p = $p;

                    return false;
                }
                $st[$n++] = $c === '(' ? ')' : ($c === '[' ? ']' : '}');
                $p++;
            } elseif (($c === ')' || $c === ']' || $c === '}') && $n > 0) {
                $n--;
                if ($st[$n] !== $c) {
                    $this->p = $p;

                    return false;
                }
                $p++;
            } elseif ($c === ']' && $start + 1 !== $p && $n === 0) {
                $this->p = $p;

                return true;
            } elseif ($c === '"' || $c === "'" || $c === '`') {
                if (!$this->str($p)) {
                    return false;
                }
                $p = $this->p + 1;
                $startOfValue = $p;
            } elseif ($c === ':' && $n === 0) {
                $this->p = $p;

                return false;
            } elseif ($c === ' ' || $c === "\n" || $c === "\t" || $c === "\r" || $c === "\x0c") {
                $this->p = $p;

                return false;
            } elseif ($c === '/' && $startOfValue === $p) {
                $this->p = $p;

                return false;
            } elseif ($c === '$' && $s[$p + 1] === '{') {
                $this->p = $p;

                return false;
            } elseif ($c === '!' && $n === 0) {
                // An `!` at the top-level is invalid. We don't allow things to end with `!important` either as we have
                // dedicated syntax for this.
                $this->p = $p;

                return false;
            } else {
                $p++;
            }
        }
        $this->p = $p;

        return false;
    }

    // ------------------------------------------------------------------------------------------------------------
    // arbitrary_value_machine.rs
    private function arbValue(int $p): bool
    {
        $s = $this->s;
        $len = $this->len;
        if ($s[$p] !== '[') {
            $this->p = $p;

            return false;
        }
        $start = $p;
        $p++;
        $n = 0;
        $st = [];
        while ($p < $len) {
            $p += strcspn($s, self::ARB_STOP, $p);
            if ($p >= $len) {
                $p = $len;
                break;
            }
            $c = $s[$p];
            if ($c === '\\') {
                $nx = $s[$p + 1];
                if ($nx === ' ' || $nx === "\n" || $nx === "\t" || $nx === "\r" || $nx === "\x0c") {
                    $this->p = $p + 2;

                    return false;
                }
                $p += 2;
            } elseif ($c === '(' || $c === '[' || $c === '{') {
                if ($n >= 32) {
                    $this->p = $p;

                    return false;
                }
                $st[$n++] = $c === '(' ? ')' : ($c === '[' ? ']' : '}');
                $p++;
            } elseif (($c === ')' || $c === ']' || $c === '}') && $n > 0) {
                $n--;
                if ($st[$n] !== $c) {
                    $this->p = $p;

                    return false;
                }
                $p++;
            } elseif ($c === ']' && $start + 1 !== $p && $n === 0) {
                $this->p = $p;

                return true;
            } elseif ($c === '"' || $c === "'" || $c === '`') {
                if (!$this->str($p)) {
                    return false;
                }
                $p = $this->p + 1;
            } elseif ($c === ' ' || $c === "\n" || $c === "\t" || $c === "\r" || $c === "\x0c") {
                $this->p = $p;

                return false;
            } elseif ($c === '$' && $s[$p + 1] === '{') {
                $this->p = $p;

                return false;
            } else {
                $p++;
            }
        }
        $this->p = $p;

        return false;
    }

    // ------------------------------------------------------------------------------------------------------------
    // arbitrary_variable_machine.rs
    private function arbVar(int $p): bool
    {
        $s = $this->s;
        $len = $this->len;
        if ($s[$p] !== '(') {
            $this->p = $p;

            return false;
        }
        $n1 = $s[$p + 1];
        if ($n1 === '-') {
            $p++;

            return $this->arbVarParsing($p);
        }
        if ($n1 >= 'a' && $n1 <= 'z') {
            $p++;
            // ParsingDataTypeState
            while ($p < $len) {
                $c = $s[$p];
                if (($c >= 'a' && $c <= 'z') || $c === '-') {
                    $p++;
                } elseif ($c === ':') {
                    if ($s[$p + 1] === '-') {
                        $p++;

                        return $this->arbVarParsing($p);
                    }
                    $this->p = $p;

                    return false;
                } else {
                    $this->p = $p;

                    return false;
                }
            }
            $this->p = $p;

            return false;
        }
        $this->p = $p;

        return false;
    }

    private function arbVarParsing(int $p): bool
    {
        $s = $this->s;
        $len = $this->len;
        if (!$this->cssVar($p)) {
            return false;
        }
        $p = $this->p;
        if ($s[$p + 1] !== ',') {
            $p++;
            $this->p = $p;

            return $s[$p] === ')';
        }
        $p += 2;

        // ParsingFallbackState
        $n = 0;
        $st = [];
        while ($p < $len) {
            $p += strcspn($s, self::ARB_STOP_VAR, $p);
            if ($p >= $len) {
                $p = $len;
                break;
            }
            $c = $s[$p];
            if ($c === '\\') {
                $nx = $s[$p + 1];
                if ($nx === ' ' || $nx === "\n" || $nx === "\t" || $nx === "\r" || $nx === "\x0c") {
                    $this->p = $p;

                    return false;
                }
                $p += 2;
            } elseif ($c === '(' || $c === '[' || $c === '{') {
                if ($n >= 32) {
                    $this->p = $p;

                    return false;
                }
                $st[$n++] = $c === '(' ? ')' : ($c === '[' ? ']' : '}');
                $p++;
            } elseif (($c === ')' || $c === ']' || $c === '}') && $n > 0) {
                $n--;
                if ($st[$n] !== $c) {
                    $this->p = $p;

                    return false;
                }
                $p++;
            } elseif ($c === ')') {
                $this->p = $p;

                return true;
            } elseif ($c === '"' || $c === "'" || $c === '`') {
                if (!$this->str($p)) {
                    return false;
                }
                $p = $this->p + 1;
            } elseif ($c === ':' && $n === 0) {
                $this->p = $p;

                return false;
            } elseif ($c === ' ' || $c === "\n" || $c === "\t" || $c === "\r" || $c === "\x0c") {
                $this->p = $p;

                return false;
            } elseif ($c === '$' && $s[$p + 1] === '{') {
                $this->p = $p;

                return false;
            } else {
                $p++;
            }
        }
        $this->p = $p;

        return false;
    }

    // ------------------------------------------------------------------------------------------------------------
    // css_variable_machine.rs
    private function cssVar(int $p): bool
    {
        $s = $this->s;
        if ($s[$p] !== '-' || $s[$p + 1] !== '-') {
            $this->p = $p;

            return false;
        }
        $len = $this->len;
        $start = $p;
        $p += 2;
        while ($p < $len) {
            $c = $s[$p];
            if (strspn($s, self::$CSSRUN, $p, 1) === 1) {
                // a run of identifier characters: all but the last one just advance
                $p += strspn($s, self::$CSSRUN, $p) - 1;
                $n = $s[$p + 1];
                if ($n === '\\') {
                    $p++;
                    continue;
                }
                $this->p = $p;

                return $p - $start >= 2;
            }
            if ($c === '\\') {
                $n = $s[$p + 1];
                if ($n === ' ' || $n === "\n" || $n === "\t" || $n === "\r" || $n === "\x0c" || $n === "\0") {
                    $this->p = $p;

                    return false;
                }
                $p += 2;
            } else {
                $this->p = $p;

                return false;
            }
        }
        $this->p = $p;

        return false;
    }

    // ------------------------------------------------------------------------------------------------------------
    // string_machine.rs
    private function str(int $p): bool
    {
        $s = $this->s;
        $q = $s[$p];
        if ($q !== '"' && $q !== "'" && $q !== '`') {
            $this->p = $p;

            return false;
        }
        $len = $this->len;
        $mask = "\\\t\n\x0c\r " . $q;
        $p++;
        while ($p < $len) {
            $p += strcspn($s, $mask, $p);
            if ($p >= $len) {
                $p = $len;
                break;
            }
            $c = $s[$p];
            if ($c === '\\') {
                $n = $s[$p + 1];
                if ($n === ' ' || $n === "\n" || $n === "\t" || $n === "\r" || $n === "\x0c") {
                    $this->p = $p;

                    return false;
                }
                $p += 2;
            } elseif ($c === $q) {
                $this->p = $p;

                return true;
            } else {
                $this->p = $p; // whitespace

                return false;
            }
        }
        $this->p = $p;

        return false;
    }
}
