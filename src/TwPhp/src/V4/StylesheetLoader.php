<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

/**
 * Resolves and loads the stylesheets of `@import` / `@reference` (the PHP counterpart of `loadStylesheet` in
 * `@tailwindcss/node`): `tailwindcss` and its sub-paths come from the bundled copy (resources/v4), relative ids from
 * the importing file's directory and bare ids from `node_modules` (package.json `style` field / `exports` `style`
 * condition, then `<id>.css`, then `index.css`).
 *
 * Files must live inside one of the allowed roots (the project directories you pass): a path that is lexically inside a
 * `node_modules` directory below an allowed root is trusted even when it is a symlink to a package store (npm/pnpm).
 */
final class StylesheetLoader
{
    private const BUNDLED = [
        'tailwindcss' => 'index.css',
        'tailwindcss/index' => 'index.css',
        'tailwindcss/index.css' => 'index.css',
        'tailwindcss/theme' => 'theme.css',
        'tailwindcss/theme.css' => 'theme.css',
        'tailwindcss/preflight' => 'preflight.css',
        'tailwindcss/preflight.css' => 'preflight.css',
        'tailwindcss/utilities' => 'utilities.css',
        'tailwindcss/utilities.css' => 'utilities.css',
    ];

    /** @var list<string> */
    private $roots;
    /** @var bool when false (the default for builds of trusted CSS) any readable file may be imported */
    private $confine;
    /** @var callable|null */
    private $onDependency;
    /** @var int */
    private $maxBytes;
    /** @var bool */
    private $preflight;

    /**
     * @param list<string> $roots directories the loaded files must be inside when `$confine` is true
     * @param callable|null $onDependency receives the path of every file that was loaded
     * @param bool $confine enforce the roots (the stylesheet being compiled is trusted input like a config file, so
     *                      the CLI does not confine by default; Hyvä themes import modules from the whole vendor tree)
     * @param bool $preflight false: the bundled `tailwindcss/preflight.css` (also reached through `tailwindcss` /
     *                        `tailwindcss/index.css`) loads as an empty stylesheet, so the output has no CSS reset
     */
    public function __construct(array $roots, ?callable $onDependency = null, int $maxBytes = 5242880, bool $confine = false, bool $preflight = true)
    {
        $this->confine = $confine;
        $this->preflight = $preflight;
        $this->roots = [];
        foreach ($roots as $r) {
            $real = realpath($r);
            if ($real !== false) {
                $this->roots[] = $real;
            }
        }
        // the bundled copy of the `tailwindcss` package CSS imports its siblings
        $bundled = realpath(__DIR__ . '/../../resources/v4');
        if ($bundled !== false) {
            $this->roots[] = $bundled;
        }
        $this->onDependency = $onDependency;
        $this->maxBytes = $maxBytes;
    }

    /** @return callable(string,string):array{path:string,base:string,content:string} */
    public function callable(): callable
    {
        return function (string $id, string $base): array {
            return $this->load($id, $base);
        };
    }

    /** @return array{path:string,base:string,content:string} */
    public function load(string $id, string $base): array
    {
        $path = $this->resolve($id, $base);
        if ($path === null) {
            throw new \Exception("Could not resolve '$id' from '$base'");
        }
        if ($this->onDependency !== null) {
            ($this->onDependency)($path);
        }
        if (!$this->preflight && $path === self::bundledPreflight()) {
            return ['path' => $path, 'base' => dirname($path), 'content' => ''];
        }
        // F-07: a regular file, read through one handle with a hard limit (filesize() is 0 for /proc files and not trusted)
        try {
            $content = \Hyva\TwPhp\Util\BoundedFile::read($path, $this->maxBytes);
        } catch (\LengthException $e) {
            throw new \Exception("The stylesheet '$id' is too large.");
        } catch (\RuntimeException $e) {
            throw new \Exception("Could not read '$path'");
        }
        return ['path' => $path, 'base' => dirname($path), 'content' => $content];
    }

    /** Whether a (real) path may be loaded under the confinement setting; true when imports are not confined. */
    public function isAllowedPath(string $path): bool
    {
        $real = realpath($path);
        return $real !== false && $this->allowed($real, $real, false);
    }

    private static function bundledPreflight(): string
    {
        $file = __DIR__ . '/../../resources/v4/preflight.css';
        $real = realpath($file);
        return $real !== false ? $real : $file;
    }

    public function resolve(string $id, string $base): ?string
    {
        if (isset(self::BUNDLED[$id])) {
            $file = __DIR__ . '/../../resources/v4/' . self::BUNDLED[$id];
            $real = realpath($file);
            return $real !== false ? $real : $file;
        }
        if ($id === '' || strpos($id, "\0") !== false) {
            return null;
        }

        if ($id[0] === '.' || $id[0] === '/') {
            $candidate = $id[0] === '/' ? $id : $base . '/' . $id;
            return $this->file($candidate, false);
        }

        // bare id: look for node_modules/<id> in the base and its parents
        $dir = $base;
        for ($i = 0; $i < 64; $i++) {
            $found = $this->inPackage($dir . '/node_modules', $id);
            if ($found !== null) {
                return $found;
            }
            $parent = dirname($dir);
            if ($parent === $dir) {
                break;
            }
            $dir = $parent;
        }
        return null;
    }

    private function inPackage(string $modules, string $id): ?string
    {
        if (!is_dir($modules)) {
            return null;
        }
        $parts = explode('/', $id);
        $name = $parts[0][0] === '@' && isset($parts[1]) ? $parts[0] . '/' . $parts[1] : $parts[0];
        $sub = substr($id, strlen($name));
        $pkgDir = $modules . '/' . $name;
        if (!is_dir($pkgDir)) {
            return $this->file($modules . '/' . $id, true);
        }

        $json = is_file($pkgDir . '/package.json') ? json_decode((string) @file_get_contents($pkgDir . '/package.json'), true) : null;
        $json = is_array($json) ? $json : [];

        if ($sub === '') {
            // `exports["."]` with the `style` condition, then the `style` main field, then index.css
            $target = self::exportTarget($json['exports'] ?? null, '.');
            if ($target === null && isset($json['style']) && is_string($json['style'])) {
                $target = $json['style'];
            }
            if ($target !== null) {
                $f = $this->file($pkgDir . '/' . ltrim($target, './'), true);
                if ($f !== null) {
                    return $f;
                }
            }
            return $this->file($pkgDir . '/index', true);
        }

        $target = self::exportTarget($json['exports'] ?? null, '.' . $sub);
        if ($target !== null) {
            $f = $this->file($pkgDir . '/' . ltrim($target, './'), true);
            if ($f !== null) {
                return $f;
            }
        }
        return $this->file($pkgDir . $sub, true);
    }

    /** @param mixed $exports */
    private static function exportTarget($exports, string $key): ?string
    {
        if (!is_array($exports)) {
            return is_string($exports) && $key === '.' ? $exports : null;
        }
        $entry = $exports[$key] ?? ($key === '.' && !isset($exports['.']) && !self::hasSubpaths($exports) ? $exports : null);
        return self::pickStyle($entry);
    }

    /** @param array<mixed> $exports */
    private static function hasSubpaths(array $exports): bool
    {
        foreach ($exports as $k => $_) {
            if (is_string($k) && $k !== '' && $k[0] === '.') {
                return true;
            }
        }
        return false;
    }

    /** @param mixed $entry */
    private static function pickStyle($entry): ?string
    {
        if (is_string($entry)) {
            return $entry;
        }
        if (is_array($entry)) {
            foreach ($entry as $condition => $value) {
                if ($condition === 'style' || $condition === 'default' || is_int($condition)) {
                    $r = self::pickStyle($value);
                    if ($r !== null) {
                        return $r;
                    }
                }
            }
        }
        return null;
    }

    /** Tries the path as is, with `.css`, and as a directory with `index.css`; applies the confinement rule. */
    private function file(string $path, bool $viaModules): ?string
    {
        foreach ([$path, $path . '.css', $path . '/index.css'] as $f) {
            if (!is_file($f)) {
                continue;
            }
            $real = realpath($f);
            if ($real === false) {
                continue;
            }
            if ($this->allowed($f, $real, $viaModules)) {
                return $real;
            }
        }
        return null;
    }

    private function allowed(string $lexical, string $real, bool $viaModules): bool
    {
        if (!$this->confine) {
            return true;
        }
        foreach ($this->roots as $r) {
            if ($real === $r || strncmp($real, $r . DIRECTORY_SEPARATOR, strlen($r) + 1) === 0) {
                return true;
            }
        }
        // a package lexically inside `<dir>/node_modules/` is trusted (npm/pnpm link packages from a store outside the
        // project) when `<dir>` is inside a root or an ancestor of one (monorepos hoist node_modules)
        $pos = strpos($lexical, '/node_modules/');
        if ($viaModules && $pos !== false && strpos($lexical, '/../') === false) {
            $dir = realpath(substr($lexical, 0, $pos));
            if ($dir !== false) {
                foreach ($this->roots as $r) {
                    if ($dir === $r || strncmp($dir, $r . '/', strlen($r) + 1) === 0 || strncmp($r, $dir . '/', strlen($dir) + 1) === 0) {
                        return true;
                    }
                }
            }
        }
        return false;
    }
}
