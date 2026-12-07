<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Port\Scan;

/**
 * Port of the `ignore` crate's `Gitignore` matcher (the Tailwind fork): globs with last-match-wins semantics,
 * `!` whitelists, directory-only globs, `only_on_files`.
 *
 * Matching uses one combined PCRE per chunk of globs: the alternatives are ordered from the last glob to the first, so
 * the first alternative that matches (reported through `(*MARK)`) is the glob that wins.
 */
final class Gitignore implements IgnoreMatcher
{
    private const CHUNK = 200;
    /** Bounds for ignore files from disk */
    public const MAX_FILE_BYTES = 1048576;
    public const MAX_LINES = 20000;

    /** @var string */
    public $root;
    /** @var bool */
    private $onlyOnFiles;
    /** @var list<array{0:string,1:bool,2:bool}> regex fragment, whitelist, dir only */
    private $globs = [];
    /** @var array<int,list<array{0:string,1:array<int,int>}>> */
    private $compiled = [];

    public function __construct(string $root, bool $onlyOnFiles = false)
    {
        if (strncmp($root, './', 2) === 0) {
            $root = substr($root, 2);
        }
        $this->root = $root === '/' ? '/' : rtrim($root, '/');
        $this->onlyOnFiles = $onlyOnFiles;
    }

    public function isEmpty(): bool
    {
        return $this->globs === [];
    }

    public function root(): string
    {
        return $this->root;
    }

    /** Adds the lines of a file (silently ignores unreadable / oversized files). */
    public function addFile(string $path): void
    {
        if (!is_file($path)) {
            return;
        }
        $size = @filesize($path);
        if ($size === false || $size > self::MAX_FILE_BYTES) {
            return;
        }
        $raw = @file_get_contents($path);
        if ($raw === false) {
            return;
        }
        if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) {
            $raw = substr($raw, 3);
        }
        $n = 0;
        foreach (explode("\n", $raw) as $line) {
            $this->addLine($line);
            if (++$n > self::MAX_LINES) {
                break;
            }
        }
    }

    public function addLine(string $line): void
    {
        if ($line !== '' && $line[0] === '#') {
            return;
        }
        if (substr($line, -2) !== '\\ ') {
            $line = rtrim($line, " \t\r\n\f\v");
        }
        if ($line === '') {
            return;
        }
        $white = false;
        $dirOnly = false;
        $absolute = false;
        if (strncmp($line, '\\!', 2) === 0 || strncmp($line, '\\#', 2) === 0) {
            $line = substr($line, 1);
            $absolute = $line !== '' && $line[0] === '/';
        } else {
            if ($line[0] === '!') {
                $white = true;
                $line = substr($line, 1);
            }
            if ($line !== '' && $line[0] === '/') {
                $line = substr($line, 1);
                $absolute = true;
            }
        }
        if ($line !== '' && substr($line, -1) === '/') {
            $dirOnly = true;
            $line = substr($line, 0, -1);
            if ($line !== '' && substr($line, -1) === '\\') {
                $line = substr($line, 0, -1);
            }
        }
        $actual = $line;
        if (!$absolute && strpos($line, '/') === false) {
            if (!(strncmp($actual, '**/', 3) === 0 || $actual === '**')) {
                $actual = '**/' . $actual;
            }
        }
        if (substr($actual, -3) === '/**') {
            $actual .= '/*';
        }
        $re = Glob::toRegex($actual);
        if ($re === null) {
            return;
        }
        $this->globs[] = [$re, $white, $dirOnly];
        $this->compiled = [];
    }

    /** @return array<int,list<array{0:string,1:array<int,int>}>> chunks, last glob first */
    private function compile(bool $isDir): array
    {
        $key = $isDir ? 1 : 0;
        if (isset($this->compiled[$key])) {
            return $this->compiled[$key];
        }
        $idx = [];
        foreach ($this->globs as $i => $g) {
            if ($isDir || !$g[2]) {
                $idx[] = $i;
            }
        }
        $idx = array_reverse($idx);
        $chunks = [];
        foreach (array_chunk($idx, self::CHUNK) as $part) {
            $alts = [];
            foreach ($part as $i) {
                $alts[] = $this->globs[$i][0] . '(*MARK:' . $i . ')';
            }
            $chunks[] = '~^(?:' . implode('|', $alts) . ')\z~s';
        }

        return $this->compiled[$key] = $chunks;
    }

    public function matched(string $path, bool $isDir): int
    {
        if ($this->globs === [] || ($this->onlyOnFiles && $isDir)) {
            return IgnoreMatcher::NONE;
        }
        $p = $this->strip($path);
        foreach ($this->compile($isDir) as $re) {
            if (preg_match($re, $p, $m) === 1 && isset($m['MARK'])) {
                return $this->globs[(int) $m['MARK']][1] ? IgnoreMatcher::WHITELIST : IgnoreMatcher::IGNORE;
            }
        }

        return IgnoreMatcher::NONE;
    }

    /**
     * `Gitignore::matched_path_or_any_parents`: the result for the path itself, or else for the nearest parent directory
     * (up to the root of this matcher) that has a match. Only meaningful for paths below the root.
     */
    public function matchedPathOrAnyParents(string $path, bool $isDir): int
    {
        if ($this->globs === []) {
            return IgnoreMatcher::NONE;
        }

        $m = $this->matched($path, $isDir);
        if ($m !== IgnoreMatcher::NONE) {
            return $m;
        }

        $root = $this->root;
        while (true) {
            $parent = dirname($path);
            if ($parent === $path || $parent === '.' || strlen($parent) <= strlen($root)) {
                return IgnoreMatcher::NONE;
            }
            $m = $this->matched($parent, true);
            if ($m !== IgnoreMatcher::NONE) {
                return $m;
            }
            $path = $parent;
        }
    }

    private function strip(string $path): string
    {
        if (strncmp($path, './', 2) === 0) {
            $path = substr($path, 2);
        }
        if (strpos($path, '/') !== false && $this->root !== '.') {
            $r = $this->root;
            if ($r === '') {
                // the empty root strips nothing but a leading slash
            } elseif ($path === $r) {
                $path = '';
            } else {
                $prefix = $r === '/' ? '/' : $r . '/';
                if (strncmp($path, $prefix, strlen($prefix)) === 0) {
                    $path = substr($path, strlen($prefix));
                }
            }
            if ($path !== '' && $path[0] === '/') {
                $path = substr($path, 1);
            }
        }

        return $path;
    }
}
