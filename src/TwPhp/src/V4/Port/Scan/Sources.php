<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Port\Scan;

/**
 * Port of `scanner/sources.rs` (Tailwind CSS 4.3): public `{base, pattern, negated}` entries -> private source entries
 * (`auto` | `external` | `pattern` | `ignored`) with the static parts of a pattern hoisted into the (canonical) base,
 * auto sources that are git-ignored promoted to external sources, and concrete patterns restricted to their own files.
 */
final class Sources
{
    public const AUTO = 'auto';
    public const EXTERNAL = 'external';
    public const PATTERN = 'pattern';
    public const IGNORED = 'ignored';

    /**
     * @param list<array{base:string,pattern:string,negated:bool}> $entries
     *
     * @return list<array{type:string,base:string,pattern:string}>
     */
    public static function toPrivate(array $entries): array
    {
        // Perform brace expansion, then optimize (hoist the static parts of the pattern into the base)
        $expanded = [];
        foreach ($entries as $e) {
            $patterns = Glob::expandBraces($e['pattern']);
            if ($patterns === null) {
                $patterns = [$e['pattern']];
            }
            foreach ($patterns as $p) {
                $expanded[] = self::optimize(['base' => $e['base'], 'pattern' => $p, 'negated' => (bool) $e['negated']]);
            }
        }

        // Compiled `.gitignore` matchers are cached per directory so each `.gitignore` file is read and parsed at most
        // once (a cached `null` means the directory has no `.gitignore` file).
        /** @var array<string,Gitignore|null> $gitignores */
        $gitignores = [];

        // Boundary for the `.gitignore` walk when a source is not inside a git repository
        $cwd = getcwd();
        $cwd = $cwd === false ? null : (realpath($cwd) ?: $cwd);

        // Convert from public to private source entries
        $out = [];
        foreach ($expanded as $e) {
            $source = self::convert($e);

            // Promote auto-sources to external sources if they were gitignored
            if ($source['type'] === self::AUTO) {
                $base = $source['base'];
                $insideGitRepo = false;
                foreach (self::ancestors($base) as $dir) {
                    if (file_exists(self::join($dir, '.git'))) {
                        $insideGitRepo = true;
                        break;
                    }
                }

                // Walk up from the folder, applying each `.gitignore` relative to the directory that contains it
                // (matching git), and stop at the git repository root so `.gitignore` files outside of the repo are
                // not considered.
                foreach (self::ancestors($base) as $dir) {
                    if (!array_key_exists($dir, $gitignores)) {
                        $file = self::join($dir, '.gitignore');
                        $gi = null;
                        if (is_file($file)) {
                            $gi = new Gitignore($dir);
                            $gi->addFile($file);
                        }
                        $gitignores[$dir] = $gi;
                    }

                    $gitignore = $gitignores[$dir];
                    if ($gitignore !== null && $gitignore->matchedPathOrAnyParents($base, true) === IgnoreMatcher::IGNORE) {
                        $source = ['type' => self::EXTERNAL, 'base' => $base, 'pattern' => ''];
                        break;
                    }

                    // Stop at the git repository root.
                    if (file_exists(self::join($dir, '.git'))) {
                        break;
                    }

                    // Without a git repository there is no repository root to stop at. Stop once the directory contains
                    // the current working directory instead, so `.gitignore` files outside of the project (e.g. in the
                    // user's home directory) can never promote a source to an external source.
                    if (!$insideGitRepo && $cwd !== null && self::startsWith($cwd, $dir)) {
                        break;
                    }
                }
            }

            $out[] = $source;
        }

        return self::expandRestrictedPatterns($out);
    }

    /** `Path::ancestors()`: the path itself first, then every parent up to the root. @return list<string> */
    private static function ancestors(string $path): array
    {
        $out = [];
        while (true) {
            $out[] = $path;
            $parent = dirname($path);
            if ($parent === $path || $parent === '.') {
                break;
            }
            $path = $parent;
        }

        return $out;
    }

    /** `Path::starts_with`: component-wise. */
    private static function startsWith(string $path, string $prefix): bool
    {
        if ($prefix === '/' || $path === $prefix) {
            return $prefix === '/' ? ($path !== '' && $path[0] === '/') : true;
        }

        return strncmp($path, rtrim($prefix, '/') . '/', strlen(rtrim($prefix, '/')) + 1) === 0;
    }

    public static function join(string $base, string $path): string
    {
        if ($path === '') {
            return rtrim($base, '/') === '' ? '/' : $base . '/';
        }
        if ($path[0] === '/') {
            return $path;
        }

        return $base === '' ? $path : rtrim($base, '/') . '/' . $path;
    }

    /**
     * Rust's `Path::components()` of a pattern: `['root']`, `['cur']`, `['parent']` or `['normal', name]` (repeated
     * separators and `.` in the middle are normalized away, a leading `.` stays).
     *
     * @return list<array{0:string,1:string}>
     */
    private static function components(string $pattern): array
    {
        $out = [];
        if ($pattern !== '' && $pattern[0] === '/') {
            $out[] = ['root', ''];
        }
        $first = true;
        foreach (explode('/', $pattern) as $part) {
            if ($part === '') {
                continue;
            }
            if ($part === '.') {
                if ($first && $out === []) {
                    $out[] = ['cur', ''];
                }
            } elseif ($part === '..') {
                $out[] = ['parent', ''];
            } else {
                $out[] = ['normal', $part];
            }
            $first = false;
        }

        return $out;
    }

    /** `path_to_posix_string` of a list of components (only `parent`, `cur` and `normal` occur in a pattern). */
    private static function posix(array $components): string
    {
        $parts = [];
        $rooted = false;
        foreach ($components as $c) {
            switch ($c[0]) {
                case 'root':
                    $rooted = true;
                    if ($parts === []) {
                        $parts[] = '';
                    }
                    break;
                case 'cur':
                    $parts[] = '.';
                    break;
                case 'parent':
                    $parts[] = '..';
                    break;
                default:
                    $parts[] = $c[1];
            }
        }
        $result = implode('/', $parts);

        return $result === '' && $rooted ? '/' : $result;
    }

    /**
     * Optimize a public source entry by moving all the static parts of the pattern to the base:
     *
     *   - `{ base: '/', pattern: 'src/**\/*.html' }`        -> `{ base: '/src', pattern: '/**\/*.html' }`
     *   - `{ base: '/', pattern: 'src/examples/index.html' }` -> `{ base: '/src/examples', pattern: '/index.html' }`
     *   - `{ base: '/', pattern: 'src/examples' }`          -> `{ base: '/src/examples', pattern: '/**\/*' }`
     *
     * A file stays in the pattern (the base is always a directory). The base is canonicalized so we always work with
     * the correctly resolved path.
     *
     * @param array{base:string,pattern:string,negated:bool} $e
     *
     * @return array{base:string,pattern:string,negated:bool}
     */
    public static function optimize(array $e): array
    {
        $real = realpath($e['base']);
        if ($real === false) {
            return $e;
        }
        $base = $real;

        $newPattern = [];
        $inPattern = false;

        $components = self::components($e['pattern']);
        $count = count($components);
        foreach ($components as $i => $component) {
            if ($inPattern) {
                $newPattern[] = $component;
                continue;
            }

            switch ($component[0]) {
                // Ignore the current dir, e.g. `.`
                case 'cur':
                    break;

                // Go up a directory, e.g. `..`
                case 'parent':
                    $base = dirname($base);
                    break;

                // Absolute path: bypass the `base` entirely
                case 'root':
                    $base = '/';
                    break;

                default:
                    $part = $component[1];

                    // Once we hit a component that contains a wildcard character, then we can't change the base anymore
                    // and we must move to the pattern part.
                    if (strpos($part, '*') !== false) {
                        $newPattern[] = $component;
                        $inPattern = true;
                    }

                    // File or folder, but not the last component
                    elseif ($i + 1 < $count) {
                        $base = self::join($base, $part);
                    }

                    // Last file or folder. If it's a folder, we move it to the base, otherwise we move it to the pattern.
                    elseif (is_dir(self::join($base, $part))) {
                        $base = self::join($base, $part);
                    } else {
                        $newPattern[] = $component;
                    }
            }
        }

        $e['base'] = $base;
        $pattern = self::posix($newPattern);

        if ($pattern === '') {
            $pattern = '/**/*';
        } elseif ($pattern[0] !== '/') {
            $pattern = '/' . $pattern;
        }
        $e['pattern'] = $pattern;

        return $e;
    }

    /**
     * Convert a public source entry to a source entry (`From<PublicSourceEntry> for SourceEntry`).
     *
     * @param array{base:string,pattern:string,negated:bool} $e
     *
     * @return array{type:string,base:string,pattern:string}
     */
    public static function convert(array $e): array
    {
        if ($e['negated']) {
            return ['type' => self::IGNORED, 'base' => $e['base'], 'pattern' => $e['pattern']];
        }

        $auto = $e['pattern'] === '/**/*' || is_dir(self::join($e['base'], $e['pattern']));
        if (!$auto) {
            return ['type' => self::PATTERN, 'base' => $e['base'], 'pattern' => $e['pattern']];
        }

        $inside = false;
        foreach (DefaultRules::ignoredContentDirs() as $dir) {
            if (strpos($e['base'], '/' . $dir . '/') !== false || substr($e['base'], -strlen($dir) - 1) === '/' . $dir) {
                $inside = true;
                break;
            }
        }

        return ['type' => $inside ? self::EXTERNAL : self::AUTO, 'base' => $e['base'], 'pattern' => $e['pattern']];
    }

    /**
     * Concrete patterns (no `**`) must not walk everything next to them: ignore everything in their base and allow only
     * the pattern (`*` + `!<pattern>`, with allow rules for the parent folders of the pattern), unless another source
     * already walks that base.
     *
     * @param list<array{type:string,base:string,pattern:string}> $sources
     *
     * @return list<array{type:string,base:string,pattern:string}>
     */
    private static function expandRestrictedPatterns(array $sources): array
    {
        $unrestrictedRoots = [];
        $patternRoots = [];
        foreach ($sources as $s) {
            if ($s['type'] === self::AUTO || $s['type'] === self::EXTERNAL) {
                $unrestrictedRoots[] = $s['base'];
            } elseif ($s['type'] === self::PATTERN) {
                $patternRoots[] = $s['base'];
                if (strpos($s['pattern'], '**') !== false) {
                    $unrestrictedRoots[] = $s['base'];
                }
            }
        }

        $restrictedRoots = [];
        $expanded = [];

        foreach ($sources as $source) {
            if ($source['type'] !== self::PATTERN) {
                $expanded[] = $source;
                continue;
            }
            $base = $source['base'];
            $pattern = $source['pattern'];

            // `base` is already included by another `@source` that we know should be walked. This includes the case
            // where `base` is _nested_ inside such a root, because everything under an unrestricted root is walked
            // already. Restricting it would incorrectly hide siblings that the broader source is supposed to pick up.
            $covered = false;
            foreach ($unrestrictedRoots as $root) {
                if (self::startsWith($base, $root)) {
                    $covered = true;
                    break;
                }
            }
            if ($covered) {
                $expanded[] = $source;
                continue;
            }

            // Ignore everything in the directory. We will later add the specific patterns we are interested in.
            if (!isset($restrictedRoots[$base])) {
                $restrictedRoots[$base] = true;

                // When another source root is nested inside this base (an unrestricted root, or the base of another
                // restricted pattern, which is walked from its own root with its own rules) only ignore direct children
                // so the nested root can still be walked.
                $hasNestedRoot = false;
                foreach ($unrestrictedRoots as $root) {
                    if (self::startsWith($root, $base)) {
                        $hasNestedRoot = true;
                        break;
                    }
                }
                if (!$hasNestedRoot) {
                    foreach ($patternRoots as $root) {
                        if ($root !== $base && self::startsWith($root, $base)) {
                            $hasNestedRoot = true;
                            break;
                        }
                    }
                }

                $expanded[] = ['type' => self::IGNORED, 'base' => $base, 'pattern' => $hasNestedRoot ? '/*' : '*'];
            }

            // Ensure to _include_ parent paths, otherwise the `*` from above would block walking the folders that need
            // to be walked.
            //
            //   @source './src/ba*/*.html';   =>   *  /  !/ba*/  /  !/ba*/*.html
            $components = self::components($pattern);
            $dir = [];
            for ($i = 0, $n = count($components); $i < $n - 1; $i++) {
                $c = $components[$i];
                if ($c[0] === 'root' || $c[0] === 'cur') {
                    continue;
                }
                $dir[] = $c;

                $expanded[] = [
                    'type' => self::IGNORED,
                    'base' => $base,
                    'pattern' => '!/' . ltrim(self::posix($dir), '/') . '/',
                ];
            }

            // Track the original source
            $expanded[] = $source;
        }

        return $expanded;
    }
}
