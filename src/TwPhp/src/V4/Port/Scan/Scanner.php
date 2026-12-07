<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Port\Scan;

/**
 * Port of oxide's `Scanner` (scanner/mod.rs): discovers the files of the configured sources (auto source detection with
 * ignore files, `@source` patterns, `@source not`, external sources) and extracts their candidates.
 *
 * `scan()` returns all candidates (sorted, bytewise); `scanContent()` returns only the candidates not seen before, like
 * `scanFiles` of `@tailwindcss/oxide`.
 *
 * Differences by design: files above `maxFileSize` bytes are skipped (0 = unlimited; the Rust code has no limit), the
 * number of discovered entries is bounded, and an optional per-file candidate cache (JSON, mtime/ctime/size keyed) can
 * be enabled with `setCacheDir()`.
 */
final class Scanner
{
    /** @var list<array{type:string,base:string,pattern:string}> */
    private $sources;
    /** @var Walker|null */
    private $walker;
    /** @var list<array{0:string,1:string}> [path, extension] pending files */
    private $changedFiles = [];
    /** @var list<array{0:string,1:string}> pending raw content [content, extension] */
    private $changedContent = [];
    /** @var list<string> */
    private $cssFiles = [];
    /** @var list<string> */
    private $files = [];
    /** @var array<string,bool> */
    private $fileSet = [];
    /** @var array<string,bool> */
    private $candidates = [];
    /** @var CandidateCache|null */
    private $cache;
    /** @var Extractor shared so repeated lines are only extracted once */
    private $extractor;

    /** @var int */
    public $maxFileSize = 8388608;
    /** @var int|null worker processes for cold scans: null = automatic, 0/1 = in-process only */
    public $workers;
    /** @var array<string,float> phase timings in milliseconds of the last scan (for profiling) */
    public $timings = [];
    /** @var int cache misses below this many bytes are extracted in-process */
    public $parallelMinBytes = 1000000;

    /**
     * @param list<array{base:string,pattern:string,negated?:bool}> $sources
     * @param array{deadline?:float,maxFileSize?:int,followLinks?:bool,cacheDir?:string|null,workers?:int|null,parallelMinBytes?:int} $options
     */
    public function __construct(array $sources = [], array $options = [])
    {
        $this->extractor = new Extractor();
        // wall-time budget of the in-process extraction (the Compiler passes its request deadline; worker processes are bounded by their own run)
        $this->extractor->deadline = isset($options['deadline']) ? (float) $options['deadline'] : null;
        $norm = [];
        foreach ($sources as $s) {
            $norm[] = ['base' => (string) $s['base'], 'pattern' => (string) $s['pattern'], 'negated' => !empty($s['negated'])];
        }
        $this->sources = Sources::toPrivate($norm);
        if (isset($options['maxFileSize'])) {
            $this->maxFileSize = (int) $options['maxFileSize'];
        }
        if (array_key_exists('workers', $options)) {
            $this->workers = $options['workers'] === null ? null : (int) $options['workers'];
        } elseif (is_string(getenv('TWPHP_SCAN_WORKERS')) && ctype_digit((string) getenv('TWPHP_SCAN_WORKERS'))) {
            $this->workers = (int) getenv('TWPHP_SCAN_WORKERS');
        }
        if (isset($options['parallelMinBytes'])) {
            $this->parallelMinBytes = (int) $options['parallelMinBytes'];
        }
        if (!empty($options['cacheDir'])) {
            $this->cache = new CandidateCache((string) $options['cacheDir']);
        }
        $this->walker = $this->createWalker($this->sources, !isset($options['followLinks']) || $options['followLinks']);
    }

    public function setCacheDir(?string $dir): self
    {
        $this->cache = $dir === null ? null : new CandidateCache($dir);

        return $this;
    }

    /**
     * @param list<array{type:string,base:string,pattern:string}> $sources
     */
    private function createWalker(array $sources, bool $followLinks): ?Walker
    {
        $first = null;
        $others = [];
        /** @var list<array{0:string,1:list<string>}> $ignores [base, lines] in the order they were emitted */
        $ignores = [];
        $emit = static function (string $base, string $line) use (&$ignores): void {
            $n = count($ignores);
            if ($n > 0 && $ignores[$n - 1][0] === $base) {
                $ignores[$n - 1][1][] = $line;
            } else {
                $ignores[] = [$base, [$line]];
            }
        };
        foreach ($sources as $s) {
            $base = $s['base'];
            $type = $s['type'];
            if ($type === Sources::AUTO || $type === Sources::PATTERN || $type === Sources::EXTERNAL) {
                if ($first === null) {
                    $first = $base;
                } else {
                    $others[$base] = true;
                }
            }
            if ($type === Sources::PATTERN) {
                $pattern = $s['pattern'];
                if (strpos($pattern, '**') === false) {
                    // Specific patterns should take precedence even over git-ignored files
                    $emit($base, '!' . $pattern);
                } else {
                    // Extend auto source detection to include the extension (the pattern is already brace expanded)
                    $ext = pathinfo($pattern, PATHINFO_EXTENSION);
                    if ($ext !== '' && $this->hasExtension($pattern)) {
                        $emit($base, '!*.' . $ext);
                    }
                }
            } elseif ($type === Sources::IGNORED) {
                $emit($base, $s['pattern']);
            } elseif ($type === Sources::EXTERNAL) {
                // External sources should take precedence even over git-ignored files, but still disallow binary
                // extensions
                $emit($base, '!/**/*');
                $emit($base, DefaultRules::binaryExtensionsGlob());
            }
        }
        if ($first === null) {
            return null;
        }

        $requireGit = false;
        $p = $first;
        while (true) {
            if (file_exists($p . '/.git')) {
                $requireGit = true;
                break;
            }
            $d = dirname($p);
            if ($d === $p) {
                break;
            }
            $p = $d;
        }

        $explicit = [new DefaultRules()];
        foreach ($ignores as [$base, $lines]) {
            $gi = new Gitignore($base);
            foreach ($lines as $l) {
                $gi->addLine($l);
            }
            $explicit[] = $gi;
        }

        return new Walker(array_merge([$first], array_keys($others)), $explicit, $sources, $requireGit, $followLinks);
    }

    /** Rust's `Path::extension()`: Some only when there is a dot that is not the first character of the name. */
    private function hasExtension(string $path): bool
    {
        $b = basename($path);

        return $b !== '' && $b !== '..' && strrpos($b, '.') > 0;
    }

    /**
     * @return list<string> all candidates seen so far, sorted
     */
    public function scan(): array
    {
        $t0 = microtime(true);
        $this->scanSources();
        $this->timings['walk'] = (microtime(true) - $t0) * 1e3;
        $this->extractCandidates();
        $t1 = microtime(true);
        $c = array_map('strval', array_keys($this->candidates));
        sort($c, SORT_STRING);
        $this->timings['sort'] = (microtime(true) - $t1) * 1e3;

        return $c;
    }

    /**
     * @param list<array{file?:string,content?:string,extension:string}> $changed
     *
     * @return list<string> new candidates, sorted
     */
    public function scanContent(array $changed): array
    {
        $unknown = [];
        foreach ($changed as $c) {
            if (isset($c['file'])) {
                $f = realpath($c['file']);
                if ($f === false) {
                    continue;
                }
                if (isset($this->fileSet[$f])) {
                    $this->changedFiles[] = [$f, $c['extension']];
                } else {
                    $unknown[$f] = $c['extension'];
                }
            } elseif (isset($c['content'])) {
                $this->changedContent[] = [$c['content'], $c['extension']];
            }
        }
        if ($unknown && $this->walker !== null) {
            foreach ($this->walker->walk() as $e) {
                if ($e[1] || !isset($unknown[$e[0]])) {
                    continue;
                }
                $this->addFile($e[0]);
                $this->changedFiles[] = [$e[0], $unknown[$e[0]]];
                unset($unknown[$e[0]]);
                if (!$unknown) {
                    break;
                }
            }
        }

        return $this->extractCandidates();
    }

    private function addFile(string $path): void
    {
        $this->files[] = $path;
        $this->fileSet[$path] = true;
    }

    private function scanSources(): void
    {
        if ($this->walker === null) {
            return;
        }
        foreach ($this->walker->walk() as $e) {
            list($path, $isDir) = $e;
            if ($isDir) {
                continue;
            }
            $ext = $this->hasExtension($path) ? (string) pathinfo($path, PATHINFO_EXTENSION) : '';
            if ($ext === 'css') {
                $this->cssFiles[] = $path;
            } else {
                $this->changedFiles[] = [$path, $ext];
            }
            $this->addFile($path);
        }
    }

    /** @return list<string> new candidates (sorted) */
    private function extractCandidates(): array
    {
        $new = [];
        $files = $this->changedFiles;
        $content = $this->changedContent;
        $css = $this->cssFiles;
        $this->changedFiles = [];
        $this->changedContent = [];
        $this->cssFiles = [];

        foreach ($content as $c) {
            foreach ($this->extractor->extractFile($c[0], $c[1]) as $cand) {
                $new[$cand] = true;
            }
        }

        $tj = microtime(true);
        // Files: cache hits are merged right away, the misses are extracted (in worker processes when there are many).
        $todo = [];
        $bytes = 0;
        foreach ($files as $f) {
            $job = $this->job($f[0], $f[1], false, $new);
            if ($job !== null) {
                $todo[] = $job;
                $bytes += $job[5];
            }
        }
        foreach ($css as $f) {
            $job = $this->job($f, 'css', true, $new);
            if ($job !== null) {
                $todo[] = $job;
                $bytes += $job[5];
            }
        }
        $this->timings['jobs'] = (microtime(true) - $tj) * 1e3;
        $tw = microtime(true);
        if ($todo) {
            $redo = $todo;
            $workers = $this->workerCount(count($todo), $bytes);
            if ($workers > 1) {
                $r = ParallelExtract::run($todo, $this->cache !== null ? $this->cache->dir() : null, $workers, $this->maxFileSize, $new);
                if ($r !== null) {
                    $redo = $r;
                }
            }
            foreach ($redo as $j) {
                $raw = @file_get_contents($j[0]);
                if ($raw === false) {
                    continue;
                }
                $c = $j[2] ? Extractor::extractCssVariables($raw) : $this->extractor->extractFile($raw, $j[1]);
                if ($this->cache !== null) {
                    $this->cache->put($j[3], $j[4], $c);
                }
                foreach ($c as $cand) {
                    $new[$cand] = true;
                }
            }
        }

        $this->timings['extract'] = (microtime(true) - $tw) * 1e3;
        $fresh = [];
        foreach ($new as $c => $_) {
            $c = (string) $c;
            if (!isset($this->candidates[$c])) {
                $this->candidates[$c] = true;
                $fresh[] = $c;
            }
        }
        sort($fresh, SORT_STRING);

        return $fresh;
    }

    /**
     * Number of worker processes to use for this amount of work (1 = in-process).
     */
    private function workerCount(int $files, int $bytes): int
    {
        if ($this->workers === 0 || $this->workers === 1) {
            return 1;
        }
        if ($bytes < $this->parallelMinBytes || $files < 8) {
            return 1;
        }
        if (!ParallelExtract::available()) {
            return 1;
        }
        if ($this->workers > 1) {
            return min($this->workers, ParallelExtract::MAX_WORKERS, $files);
        }
        // automatic: about one worker per 400 KB of work, process start-up is not free
        return min(ParallelExtract::cpuCount(), ParallelExtract::MAX_WORKERS, max(1, intdiv($bytes, 400000)));
    }

    /**
     * Stats a file and consults the cache. Returns null when there is nothing left to do (hit, skipped or unreadable),
     * otherwise the extraction job.
     *
     * @param array<string,bool> $new
     *
     * @return array{0:string,1:string,2:bool,3:string,4:string,5:int}|null
     */
    private function job(string $path, string $ext, bool $cssVars, array &$new): ?array
    {
        $st = @stat($path);
        if ($st === false) {
            return null;
        }
        if ($this->maxFileSize > 0 && $st['size'] > $this->maxFileSize) {
            return null;
        }
        $sig = $st['mtime'] . '|' . $st['ctime'] . '|' . $st['size'];
        $key = $path . '|' . $ext . '|' . ($cssVars ? 'v' : 'c');
        if ($this->cache !== null) {
            $hit = $this->cache->get($key, $sig);
            if ($hit !== null) {
                foreach ($hit as $c) {
                    $new[$c] = true;
                }

                return null;
            }
        }

        return [$path, $ext, $cssVars, $key, $sig, (int) $st['size']];
    }

    /** @return list<string> */
    public function getFiles(): array
    {
        $this->scanSources();

        return $this->files;
    }
}
