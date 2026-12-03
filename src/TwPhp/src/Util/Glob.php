<?php

declare(strict_types=1);

namespace Hyva\TwPhp\Util;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/** Glob expansion with `**`, `*`, `?` and `{a,b}` support (no external dependencies). */
final class Glob
{
    /** @return list<string> absolute file paths */
    public static function expand(string $pattern, string $cwd): array
    {
        $files = [];
        foreach (self::braces($pattern) as $p) {
            $p = self::absolute($p, $cwd);
            if (!preg_match('/[*?\[]/', $p)) {
                if (is_file($p)) {
                    $files[$p] = true;
                } elseif (is_dir($p)) {
                    foreach (self::walk($p, '#^' . preg_quote(rtrim($p, '/'), '#') . '/.*$#', false) as $f) {
                        $files[$f] = true;
                    }
                }
                continue;
            }
            $segments = explode('/', $p);
            $static = [];
            foreach ($segments as $seg) {
                if (preg_match('/[*?\[]/', $seg)) {
                    break;
                }
                $static[] = $seg;
            }
            $root = implode('/', $static);
            if ($root === '' || !is_dir($root)) {
                continue;
            }
            $allowHidden = strpos($p, '/.') !== false ;
            foreach (self::walk($root, self::toRegex($p), strpos($p, 'node_modules') !== false || $allowHidden) as $f) {
                $files[$f] = true;
            }
        }
        return array_keys($files);
    }

    public static function absolute(string $p, string $cwd): string
    {
        if ($p !== '' && $p[0] === '/') {
            return $p;
        }
        while (strncmp($p, './', strlen('./')) === 0) {
            $p = (string) substr($p, 2);
        }
        return rtrim($cwd, '/') . '/' . $p;
    }

    /** @return list<string> */
    public static function braces(string $p): array
    {
        if (!preg_match('/\{([^{}]*)\}/', $p, $m, PREG_OFFSET_CAPTURE)) {
            return [$p];
        }
        $out = [];
        $before = (string) substr($p, 0, $m[0][1]);
        $after = (string) substr($p, $m[0][1] + strlen($m[0][0]));
        foreach (explode(',', $m[1][0]) as $alt) {
            foreach (self::braces($before . $alt . $after) as $r) {
                $out[] = $r;
            }
        }
        return $out;
    }

    /**
     * Glob to regex like fast-glob with its defaults (`dot: false`): `*`, `?` and `**` never match an entry whose name
     * starts with a dot, unless the pattern spells the dot itself; `[a-c]` / `[!a]` are character classes.
     */
    private static function toRegex(string $glob): string
    {
        $re = '';
        $n = strlen($glob);
        $start = true; // at the start of a path segment
        for ($i = 0; $i < $n; $i++) {
            $c = $glob[$i];
            if ($c === '*') {
                if (($glob[$i + 1] ?? '') === '*' && $start) {
                    $afterSlash = ($glob[$i + 2] ?? '') === '/';
                    if ($afterSlash || $i + 2 >= $n) {
                        // a whole `**` segment: any number of non-hidden directories
                        $re .= $afterSlash ? '(?:(?!\.)[^/]*/)*' : '(?:(?!\.)[^/]*/)*(?!\.)[^/]+';
                        $i += $afterSlash ? 2 : 1;
                        $start = true;
                        continue;
                    }
                }
                while (($glob[$i + 1] ?? '') === '*') {
                    $i++;
                }
                $re .= ($start ? '(?!\.)' : '') . '[^/]*';
                $start = false;
            } elseif ($c === '?') {
                $re .= $start ? '[^/.]' : '[^/]';
                $start = false;
            } elseif ($c === '[' && ($close = strpos($glob, ']', $i + 2)) !== false) {
                $body = (string) substr($glob, $i + 1, $close - $i - 1);
                $neg = $body !== '' && ($body[0] === '!' || $body[0] === '^');
                $body = $neg ? (string) substr($body, 1) : $body;
                $re .= '[' . ($neg ? '^' : '') . ($start && $neg ? '.' : '') . str_replace(['\\', ']', '[', '#'], ['\\\\', '\\]', '\\[', '\\#'], $body) . ']';
                $i = $close;
                $start = false;
            } elseif ($c === '/') {
                $re .= '/';
                $start = true;
            } else {
                $re .= preg_quote($c, '#');
                $start = false;
            }
        }
        return '#^' . $re . '$#';
    }

    /** @return iterable<string> */
    private static function walk(string $root, string $regex, bool $includeIgnored): iterable
    {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY,
        );
        // Confinement: never return files whose real location is outside the glob's static root
        // (symlinks to /etc/passwd and the like), and never descend into symlinked directories.
        $realRoot = realpath($root);
        if ($realRoot === false) {
            return;
        }
        $realRoot = rtrim(str_replace('\\', '/', $realRoot), '/') . '/';
        foreach ($it as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $real = $file->getRealPath();
            if ($real === false || strncmp(str_replace('\\', '/', $real), $realRoot, strlen($realRoot)) !== 0) {
                continue;
            }
            $path = str_replace('\\', '/', $file->getPathname());
            if (!$includeIgnored && (strpos($path, '/node_modules/') !== false || strpos($path, '/.git/') !== false)) {
                continue;
            }
            if (preg_match($regex, $path)) {
                yield $path;
            }
        }
    }
}
