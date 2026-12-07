<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Css;

use Hyva\TwPhp\CompileException;
use Hyva\TwPhp\Limits;
use Hyva\TwPhp\Css\AtRule;
use Hyva\TwPhp\Css\Node;
use Hyva\TwPhp\Css\Parser;
use Hyva\TwPhp\Css\Printer;

/**
 * `@import` inlining (the postcss-import behaviour Tailwind projects rely on).
 *
 * Only top-level imports that precede other rules are inlined. Remote (`http:`, `//`, `data:`) imports are kept.
 * Conditions become `@media` / `@supports` / `@layer` wrappers. A file is read only when its real path is inside one
 * of the allowed roots, so an import can never reach outside the project (path traversal / symlink escape).
 */
final class Imports
{
    /** @var list<string> */
    private $roots;
    /** @var Limits */
    private $limits;
    /** @var int */
    private $bytes = 0;
    /** @var array<string,true> */
    private $seen = [];

    /** @param list<string> $roots directories that imported files must live in (the first also anchors node_modules) */
    public function __construct(array $roots, ?Limits $limits = null)
    {
        $this->roots = [];
        foreach ($roots as $r) {
            $real = realpath($r);
            if ($real !== false) {
                $this->roots[] = $real;
            }
        }
        $this->limits = $limits ?? new Limits();
    }

    /** Inline the imports of `$css`, which lives in `$file` (null = relative to the first root). */
    public function inline(string $css, ?string $file = null): string
    {
        $base = $file !== null ? dirname($file) : ($this->roots[0] ?? '.');
        $nodes = Parser::parse($css);
        if (!$this->hasImport($nodes)) {
            return $css;
        }
        return Printer::print($this->process($nodes, $base, []));
    }

    /** @param list<Node> $nodes */
    private function hasImport(array $nodes): bool
    {
        foreach ($nodes as $n) {
            if ($n instanceof AtRule && $n->name === 'import') {
                return true;
            }
        }
        return false;
    }

    /**
     * @param list<Node> $nodes
     * @param list<string> $stack real paths being imported (cycle detection)
     * @return list<Node>
     */
    private function process(array $nodes, string $base, array $stack): array
    {
        if (count($stack) > $this->limits->maxNesting) {
            throw new CompileException('@import nesting is too deep.');
        }
        $out = [];
        $head = true;
        foreach ($nodes as $n) {
            if (!$n instanceof AtRule) {
                $head = false;
                $out[] = $n;
                continue;
            }
            if ($n->name === 'import' && $head && $n->nodes === null) {
                foreach ($this->expand($n, $base, $stack) as $x) {
                    $out[] = $x;
                }
                continue;
            }
            if (!in_array($n->name, ['charset', 'layer', 'import'], true) || $n->nodes !== null && $n->name !== 'layer') {
                $head = false;
            }
            $out[] = $n;
        }
        return $out;
    }

    /**
     * @param list<string> $stack
     * @return list<Node>
     */
    private function expand(AtRule $imp, string $base, array $stack): array
    {
        if (!preg_match('/^(?:url\(\s*)?(?:"((?:[^"\\\\]|\\\\.)*)"|\'((?:[^\'\\\\]|\\\\.)*)\'|([^\s)"\']+))\s*\)?\s*(.*)$/s', trim($imp->params), $m)) {
            return [$imp];
        }
        $spec = $m[1] !== '' ? $m[1] : ($m[2] !== '' ? $m[2] : $m[3]);
        $cond = trim($m[4]);
        if ($spec === '' || preg_match('~^([a-z][a-z0-9+.-]*:|//)~i', $spec) || strpos($spec, "\0") !== false) {
            return [$imp]; // remote / data URLs stay as they are
        }
        if (preg_match('~^tailwindcss/(base|components|utilities|screens|variants)(\.css)?$~', $spec)) {
            return [$imp]; // Tailwind's own legacy imports are handled by the compiler
        }
        $path = $this->resolve($spec, $base);
        if ($path === null) {
            throw new CompileException("Failed to find '$spec' for @import (it must be inside the project).");
        }
        if (in_array($path, $stack, true)) {
            throw new CompileException("Circular @import of '$spec'.");
        }
        $key = $path . "\0" . $cond;
        if (isset($this->seen[$key])) {
            return []; // like postcss-import's skipDuplicates
        }
        $this->seen[$key] = true;
        // F-07: a regular file, one handle, a hard limit (filesize() is not trusted: /proc files report 0)
        try {
            $css = \Hyva\TwPhp\Util\BoundedFile::read($path, $this->limits->maxFileSize);
        } catch (\LengthException $e) {
            throw new CompileException('Imported CSS is too large.');
        } catch (\RuntimeException $e) {
            throw new CompileException("Cannot read '$spec'.");
        }
        if (($this->bytes += strlen($css)) > $this->limits->maxCssBytes) {
            throw new CompileException('Imported CSS is too large.');
        }
        $inner = $this->process(Parser::parse($css), dirname($path), array_merge($stack, [$path]));
        return $this->wrap($inner, $cond);
    }

    private function resolve(string $spec, string $base): ?string
    {
        $candidates = [];
        $modules = [];
        if ($spec[0] === '/') {
            $candidates[] = $spec;
        } elseif ($spec[0] === '.') {
            $candidates[] = $base . '/' . $spec;
        } else {
            $candidates[] = $base . '/' . $spec;
            foreach ($this->roots as $r) {
                $candidates[] = $r . '/node_modules/' . $spec;
                $modules[$r . '/node_modules/'] = true;
            }
        }
        foreach ($candidates as $c) {
            foreach ([$c, $c . '.css', $this->packageEntry($c)] as $f) {
                $real = $f !== null && is_file($f) ? realpath($f) : false;
                if ($real === false) {
                    continue;
                }
                // packages installed by npm/pnpm are often symlinks to a store outside the project: a path that
                // lexically lives in `<root>/node_modules/` is trusted like the config is
                $viaModules = false;
                foreach ($modules as $m => $_) {
                    $viaModules = $viaModules || strncmp($f, (string) $m, strlen((string) $m)) === 0 && strpos($spec, '..') === false;
                }
                if ($viaModules || $this->inside($real)) {
                    return $real;
                }
            }
        }
        return null;
    }

    /** The stylesheet a package directory stands for: package.json `style` (then `main`, when it is CSS), else index.css. */
    private function packageEntry(string $dir): ?string
    {
        if (!is_dir($dir)) {
            return null;
        }
        $json = is_file($dir . '/package.json') ? json_decode((string)@file_get_contents($dir . '/package.json'), true) : null;
        foreach (['style', 'main'] as $field) {
            $entry = is_array($json) && isset($json[$field]) && is_string($json[$field]) ? $json[$field] : null;
            if ($entry !== null && ($field === 'style' || preg_match('/\.css$/i', $entry)) && strpos($entry, "\0") === false) {
                return $dir . '/' . $entry;
            }
        }
        return $dir . '/index.css';
    }

    private function inside(string $real): bool
    {
        foreach ($this->roots as $r) {
            if ($real === $r || strncmp($real, $r . DIRECTORY_SEPARATOR, strlen($r) + 1) === 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param list<Node> $nodes
     * @return list<Node>
     */
    private function wrap(array $nodes, string $cond): array
    {
        if ($cond === '') {
            return $nodes;
        }
        // layer(name) / layer, supports(...), then media queries
        if (preg_match('/^layer(?:\(([^)]*)\))?\s*(.*)$/s', $cond, $m)) {
            return $this->wrap([new AtRule('layer', trim($m[1]), $nodes)], trim($m[2]));
        }
        if (strncmp($cond, 'supports(', 9) === 0) {
            $depth = 0;
            for ($i = 8, $n = strlen($cond); $i < $n; $i++) {
                $depth += $cond[$i] === '(' ? 1 : ($cond[$i] === ')' ? -1 : 0);
                if ($depth === 0) {
                    return $this->wrap([new AtRule('supports', substr($cond, 8, $i - 7), $nodes)], trim(substr($cond, $i + 1)));
                }
            }
        }
        return [new AtRule('media', $cond, $nodes)];
    }
}
