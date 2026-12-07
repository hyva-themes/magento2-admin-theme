<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Port\Scan;

/**
 * Port of the directory walk of `ignore::WalkBuilder` as configured in oxide's `create_walker`
 * (follow links, hidden files included, no global gitignore, `.gitignore` honoured without a repo unless one exists in
 * an ancestor, `.ignore` files, `.git/info/exclude`) plus its `filter_entry` closure (source matching and the
 * modification time dedupe).
 */
final class Walker
{
    /** Hard bound on nesting (walkdir has none; this prevents runaway recursion). */
    private const MAX_DEPTH = 128;

    /** @var list<string> roots (first one is the main root) */
    private $roots;
    /** @var list<IgnoreMatcher> explicit ignores in the order they were added */
    private $explicit;
    /** @var list<array{type:string,base:string,pattern:string}> */
    private $sources;
    /** @var bool */
    private $requireGit;
    /** @var bool */
    private $followLinks;
    /** @var array<string,string> path -> mtime signature of every file seen so far */
    private $mtimes = [];
    /** @var array<string,array<string,mixed>> */
    private $absLevels = [];
    /** @var int */
    private $maxEntries;
    /** @var int */
    private $seen = 0;

    /**
     * @param list<string>                                          $roots
     * @param list<IgnoreMatcher>                                   $explicit
     * @param list<array{type:string,base:string,pattern:string}>   $sources
     */
    public function __construct(array $roots, array $explicit, array $sources, bool $requireGit, bool $followLinks = true, int $maxEntries = 2000000)
    {
        $this->roots = $roots;
        $this->explicit = $explicit;
        $this->sources = $sources;
        $this->requireGit = $requireGit;
        $this->followLinks = $followLinks;
        $this->maxEntries = $maxEntries;
    }

    /**
     * @return list<array{0:string,1:bool}> [path, isDir] of every entry that passes the ignore rules and the filter
     */
    public function walk(): array
    {
        $out = [];
        $this->seen = 0;
        foreach ($this->roots as $root) {
            $chain = $this->absoluteParents($root);
            $out[] = [$root, true];
            $this->descend($root, $chain, 0, [], $out);
        }

        return $out;
    }

    /** @return list<array<string,mixed>> */
    private function absoluteParents(string $root): array
    {
        $parents = [];
        $p = $root;
        while (true) {
            $d = dirname($p);
            if ($d === $p) {
                break;
            }
            $parents[] = $d;
            $p = $d;
        }
        $chain = [];
        foreach (array_reverse($parents) as $dir) {
            if (!isset($this->absLevels[$dir])) {
                $lv = $this->level($dir);
                $lv['abs'] = true;
                $lv['hasGit'] = $this->requireGit ? (file_exists($dir . '/.git') || file_exists($dir . '/.jj')) : false;
                $this->absLevels[$dir] = $lv;
            }
            $chain[] = $this->absLevels[$dir];
        }

        return $chain;
    }

    /** @return array<string,mixed> */
    private function level(string $dir): array
    {
        $ig = new Gitignore($dir);
        $ig->addFile($dir . '/.ignore');
        $gi = new Gitignore($dir);
        $gi->addFile($dir . '/.gitignore');
        $ex = new Gitignore($dir);
        $hasGit = false;
        if ($this->requireGit) {
            $git = $dir . '/.git';
            if (is_dir($git)) {
                $hasGit = true;
                $ex->addFile($git . '/info/exclude');
            } elseif (is_file($git)) {
                $hasGit = true;
                $raw = (string) @file_get_contents($git, false, null, 0, 4096);
                if (preg_match('/^gitdir:\s*(.+?)\s*$/m', $raw, $m) === 1) {
                    $gd = $m[1][0] === '/' ? $m[1] : $dir . '/' . $m[1];
                    $common = $gd;
                    $cf = (string) @file_get_contents($gd . '/commondir', false, null, 0, 4096);
                    if (trim($cf) !== '') {
                        $c = trim($cf);
                        $common = $c[0] === '/' ? $c : $gd . '/' . $c;
                    }
                    $ex->addFile($common . '/info/exclude');
                }
            }
        }
        if (!$hasGit && file_exists($dir . '/.jj')) {
            $hasGit = true;
        }

        return [
            'dir' => $dir,
            'abs' => false,
            'hasGit' => $hasGit,
            'ig' => $ig->isEmpty() ? null : $ig,
            'gi' => $gi->isEmpty() ? null : $gi,
            'ex' => $ex->isEmpty() ? null : $ex,
        ];
    }

    /**
     * @param list<array<string,mixed>> $chain
     * @param array<string,bool>        $stack  real paths of the directories being walked (symlink loop detection)
     * @param list<array{0:string,1:bool}> $out
     */
    private function descend(string $dir, array $chain, int $depth, array $stack, array &$out): void
    {
        if ($depth > self::MAX_DEPTH) {
            return;
        }
        $real = realpath($dir);
        if ($real !== false) {
            $stack[$real] = true;
        }
        $chain[] = $this->level($dir);
        $names = @scandir($dir);
        if ($names === false) {
            return;
        }
        foreach ($names as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            if (++$this->seen > $this->maxEntries) {
                return;
            }
            $path = $dir === '/' ? '/' . $name : $dir . '/' . $name;
            $isLink = is_link($path);
            if ($isLink && !$this->followLinks) {
                continue;
            }
            // follow_links(true): the type is that of the target; broken links are errors and get dropped
            if (is_dir($path)) {
                if ($this->matched($chain, $path, true) === IgnoreMatcher::IGNORE) {
                    continue;
                }
                if ($isLink) {
                    $rp = realpath($path);
                    if ($rp === false || isset($stack[$rp])) {
                        continue;
                    }
                }
                $out[] = [$path, true];
                $this->descend($path, $chain, $depth + 1, $stack, $out);
            } elseif (is_file($path)) {
                if ($this->matched($chain, $path, false) === IgnoreMatcher::IGNORE) {
                    continue;
                }
                if (!$this->matchesSources($path)) {
                    continue;
                }
                $st = @stat($path);
                if ($st !== false) {
                    $sig = $st['mtime'] . '|' . $st['ctime'] . '|' . $st['size'];
                    $prev = $this->mtimes[$path] ?? null;
                    $this->mtimes[$path] = $sig;
                    if ($prev === $sig) {
                        continue;
                    }
                }
                $out[] = [$path, false];
            }
        }
    }

    private function matchesSources(string $path): bool
    {
        foreach ($this->sources as $s) {
            $t = $s['type'];
            if ($t === Sources::AUTO || $t === Sources::EXTERNAL) {
                if ($this->startsWith($path, $s['base'])) {
                    return true;
                }
            } elseif ($t === Sources::PATTERN) {
                $pattern = $s['pattern'];
                if ($pattern === '' || $pattern[0] !== '/') {
                    $pattern = '/' . $pattern;
                }
                $base = $s['base'];
                if ($this->startsWith($path, $base)) {
                    $rem = $base === '/' ? $path : substr($path, strlen($base));
                    if ($rem === '' || $rem[0] !== '/') {
                        $rem = '/' . $rem;
                    }
                    if (Glob::match($pattern, $rem)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    private function startsWith(string $path, string $base): bool
    {
        if ($base === '' || $base === '/') {
            return true;
        }
        $base = rtrim($base, '/');

        return $path === $base || strncmp($path, $base . '/', strlen($base) + 1) === 0;
    }

    /**
     * @param list<array<string,mixed>> $chain levels from the topmost ancestor to the current directory
     */
    private function matched(array $chain, string $path, bool $isDir): int
    {
        $any = !$this->requireGit;
        if (!$any) {
            foreach ($chain as $lv) {
                if ($lv['hasGit']) {
                    $any = true;
                    break;
                }
            }
        }
        $mIg = $mGi = $mEx = IgnoreMatcher::NONE;
        $saw = false;
        for ($k = count($chain) - 1; $k >= 0; $k--) {
            $lv = $chain[$k];
            if ($mIg === IgnoreMatcher::NONE && $lv['ig'] !== null) {
                $mIg = $lv['ig']->matched($path, $isDir);
            }
            if ($any && !$saw) {
                if ($mGi === IgnoreMatcher::NONE && $lv['gi'] !== null) {
                    $mGi = $lv['gi']->matched($path, $isDir);
                }
                if ($mEx === IgnoreMatcher::NONE && $lv['ex'] !== null) {
                    $mEx = $lv['ex']->matched($path, $isDir);
                }
            }
            $saw = $saw || $lv['hasGit'];
        }
        $mExplicit = IgnoreMatcher::NONE;
        for ($k = count($this->explicit) - 1; $k >= 0; $k--) {
            $gi = $this->explicit[$k];
            if (!$this->startsWith($path, $gi->root())) {
                continue;
            }
            if ($mExplicit !== IgnoreMatcher::NONE) {
                break;
            }
            $mExplicit = $gi->matched($path, $isDir);
        }
        foreach ([$mExplicit, $mIg, $mGi, $mEx] as $m) {
            if ($m !== IgnoreMatcher::NONE) {
                return $m;
            }
        }

        return IgnoreMatcher::NONE;
    }
}
