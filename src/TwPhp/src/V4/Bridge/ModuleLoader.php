<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Bridge;

use Hyva\TwPhp\Plugin\PluginInterface;
use Hyva\TwPhp\V4\CssUtility;
use Hyva\TwPhp\V4\Plugins\LegacyPlugin;
use Hyva\TwPhp\V4\Plugins\NativePlugins;

/**
 * The default `@plugin` / `@config` loader of {@see \Hyva\TwPhp\V4\Compiler}: decides which kind of module an id is and how
 * (or whether) it may be loaded.
 *
 *  - ids registered with the `plugins` option (and, depending on `nativePlugins`, the native PHP ports of the official
 *    plugins under their npm names)                                     -> returned as they are
 *  - `*.json`                                                          -> data (never executes anything)
 *  - `*.php`                                                           -> `require`d: a plugin callable/object or a config array
 *  - `*.js|cjs|mjs|ts|mts|cts` and package names (`@tailwindcss/typography`, `daisyui`)
 *                                                                      -> loaded in Node through {@see NodeBridge}
 *
 * Options: `safe` (data only: refuse PHP and JavaScript), `allowNode` (default true), `node` (path | true | false:
 * disable), `plugins` (id => module), `nativePlugins` ('auto' = native ports only when Node cannot be used or the npm
 * package is not installed, true = always, false = never), `confineImports` + `roots` (the resolved file must lie inside one of the roots), `nodeTimeout`,
 * `nodeTotalTimeout`, `nodeMaxMessage` (bytes).
 *
 * SECURITY: PHP and JavaScript modules execute with the privileges of this process. Only ids from trusted stylesheets and
 * configs ever get here; nothing derived from content files can.
 */
final class ModuleLoader
{
    private const JS_EXTENSIONS = ['js', 'cjs', 'mjs', 'ts', 'mts', 'cts'];
    private const MAX_JSON = 5242880;

    /** @var array<string,mixed> */
    private $options;
    /** @var list<string> real paths of the allowed roots (only used with confineImports) */
    private $roots;
    /** @var string */
    private $cwd;
    /** @var callable|null function(string $realPath): void */
    private $onLoad;
    /** @var NodeBridge|null */
    private $bridge;
    /** @var array<string,mixed>|null */
    private $native;
    /** @var array<string,true> ids whose port notice was already emitted */
    private $noticed = [];

    /**
     * @param array<string,mixed> $options
     * @param list<string> $roots
     */
    public function __construct(array $options, array $roots, string $cwd, ?callable $onLoad = null)
    {
        $this->options = $options;
        $this->cwd = $cwd;
        $this->onLoad = $onLoad;
        $this->roots = [];
        foreach ($roots as $r) {
            $real = realpath($r);
            if ($real !== false) {
                $this->roots[] = rtrim($real, '/\\');
            }
        }
    }

    /**
     * @return array{path:string,base:string,module:mixed}
     */
    public function load(string $id, string $base, string $hint): array
    {
        if ($id === '' || strpos($id, "\0") !== false || strlen($id) > 4096) {
            throw new \Exception('Invalid `' . ($hint === 'config' ? '@config' : '@plugin') . '` path.');
        }
        if (preg_match('#^[A-Za-z][A-Za-z0-9+.\-]+:#', $id) === 1) {
            // `node:fs`, `data:`, `file:`, `https:` ... : only file paths and package names are modules
            throw new \Exception("Cannot load '$id': URLs and protocol specifiers are not supported (use a relative path or a package name).");
        }
        if ($base === '') {
            $base = $this->cwd;
        }

        // 1. plugins registered by the host application
        $registered = $this->options['plugins'] ?? [];
        if ($hint === 'plugin' && is_array($registered) && array_key_exists($id, $registered)) {
            return ['path' => $id, 'base' => $base, 'module' => self::adapt($registered[$id])];
        }
        $native = $hint === 'plugin' ? $this->nativeMode() : false;
        if ($native === true && isset($this->native()[$id])) {
            return $this->nativePort($id, $base);
        }

        // 2. a file we can find ourselves
        $file = $this->findFile($id, $base);
        if ($file !== null) {
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            if ($ext === 'json') {
                return $this->loadJson($file);
            }
            if ($ext === 'php') {
                return $this->loadPhp($file, $id);
            }
            if (in_array($ext, self::JS_EXTENSIONS, true)) {
                return $this->loadNode($id, $base, $hint);
            }
            throw new \Exception("Cannot load '$id': unsupported file type '.$ext' (use .php, .json or a JavaScript module).");
        }

        // 3. a package name (or a file only Node can find)
        $looksLikePath = $id[0] === '.' || $id[0] === '/' || (strlen($id) > 2 && $id[1] === ':' && ($id[2] === '\\' || $id[2] === '/'));
        if ($looksLikePath) {
            throw new \Exception("Could not resolve '$id' from '$base'");
        }
        if ($native === 'auto' && isset($this->native()[$id]) && (!$this->nodeUsable() || !self::packageInstalled($id, $base))) {
            return $this->nativePort($id, $base);
        }
        $loaded = $this->loadNode($id, $base, $hint);
        if ($hint === 'plugin') {
            $this->notice($id);
        }
        return $loaded;
    }

    public function close(): void
    {
        if ($this->bridge !== null) {
            $this->bridge->close();
            $this->bridge = null;
        }
    }

    // ------------------------------------------------------------------------------------------------------------------

    /** @return bool|string true | 'auto' | false */
    private function nativeMode()
    {
        $mode = $this->options['nativePlugins'] ?? 'auto';
        return $mode === 'auto' ? 'auto' : (bool) $mode;
    }

    /** @return array{path:string,base:string,module:mixed} */
    private function nativePort(string $id, string $base): array
    {
        $this->notice($id);
        return ['path' => $id, 'base' => $base, 'module' => $this->native()[$id]];
    }

    /** Emits the advice for an official plugin a v4 stylesheet does not need, once per id. */
    private function notice(string $id): void
    {
        $notice = NativePlugins::notice($id);
        if ($notice !== null && !isset($this->noticed[$id])) {
            $this->noticed[$id] = true;
            CssUtility::warn($notice);
        }
    }

    /** @return array<string,mixed> */
    private function native(): array
    {
        return $this->native ?? ($this->native = NativePlugins::registry());
    }

    /** @param mixed $module */
    private static function adapt($module)
    {
        return $module instanceof PluginInterface ? LegacyPlugin::adapt($module) : $module;
    }

    private function findFile(string $id, string $base): ?string
    {
        $isAbs = $id[0] === '/' || (strlen($id) > 2 && $id[1] === ':' && ($id[2] === '\\' || $id[2] === '/'));
        $relative = $id[0] === '.' || $isAbs;
        $ext = strtolower(pathinfo($id, PATHINFO_EXTENSION));
        if (!$relative && $ext !== 'php' && $ext !== 'json') {
            return null; // a package name: Node resolves it
        }
        $path = $isAbs ? $id : rtrim($base, '/\\') . '/' . $id;
        $candidates = [$path];
        if ($relative && $ext === '') {
            foreach (array_merge(['php', 'json'], self::JS_EXTENSIONS) as $e) {
                $candidates[] = $path . '.' . $e;
            }
        }
        foreach ($candidates as $c) {
            if (is_file($c)) {
                $real = realpath($c);
                if ($real !== false) {
                    return $real;
                }
            }
        }
        return null;
    }

    private function confine(string $real, string $id): void
    {
        if (empty($this->options['confineImports'])) {
            return;
        }
        foreach ($this->roots as $root) {
            if ($real === $root || strncmp($real, $root . DIRECTORY_SEPARATOR, strlen($root) + 1) === 0) {
                return;
            }
        }
        throw new \Exception("Refusing to load '$id': it resolves outside the allowed directories (confineImports).");
    }

    /** @return array{path:string,base:string,module:mixed} */
    private function loadJson(string $real): array
    {
        $this->confine($real, $real);
        $size = (int) @filesize($real);
        if ($size > self::MAX_JSON) {
            throw new \Exception("Config '$real' is too large.");
        }
        $module = json_decode((string) file_get_contents($real), true, 64);
        if (!is_array($module)) {
            throw new \Exception("Config '$real' is not valid JSON: " . json_last_error_msg());
        }
        $this->loaded($real);
        return ['path' => $real, 'base' => dirname($real), 'module' => $module];
    }

    /** @return array{path:string,base:string,module:mixed} */
    private function loadPhp(string $real, string $id): array
    {
        if (!empty($this->options['safe'])) {
            throw new \Exception("Refusing to load the PHP plugin/config '$id': safe mode only accepts JSON configs.");
        }
        $this->confine($real, $id);
        $module = self::includeFile($real);
        if ($module === null || $module === 1 || $module === true) {
            throw new \Exception("'$id' must return a plugin (callable or object) or a config array.");
        }
        $this->loaded($real);
        return ['path' => $real, 'base' => dirname($real), 'module' => self::adapt($module)];
    }

    /** @return mixed */
    private static function includeFile(string $file)
    {
        return (static function () use ($file) {
            return require $file;
        })();
    }

    /** @return array{path:string,base:string,module:mixed} */
    private function loadNode(string $id, string $base, string $hint): array
    {
        if (!empty($this->options['safe'])) {
            throw new \Exception("Refusing to load '$id': safe mode does not execute JavaScript (use a JSON config, or register a native plugin with the `plugins` option).");
        }
        if (($this->options['allowNode'] ?? true) === false || ($this->options['node'] ?? null) === false) {
            throw new \Exception("Cannot load '$id': running JavaScript through Node is disabled (`allowNode`/`node` option, --no-node). " . 'Use a PHP plugin, a native plugin from the `plugins` option, or a JSON config.');
        }
        if ($this->bridge === null) {
            $node = $this->options['node'] ?? null;
            if (!NodeBridge::isAvailable($node)) {
                throw new NodeUnavailableException("Cannot load '$id'. " . NodeBridge::unavailableMessage());
            }
            $this->bridge = new NodeBridge([
                'node' => $node,
                'cwd' => $base,
                'timeout' => $this->options['nodeTimeout'] ?? 30,
                'totalTimeout' => $this->options['nodeTotalTimeout'] ?? 300,
                'maxMessage' => $this->options['nodeMaxMessage'] ?? 67108864,
                'allowPath' => function (string $path, string $id): void {
                    $this->confine($path, $id);
                },
            ]);
        }
        $loaded = $this->bridge->loadModule($id, $base, $hint);
        $this->loaded($loaded['path']);
        return $loaded;
    }

    /** Whether `node_modules/<id>` exists in `$base` or one of its parents (where Node would look for the package). */
    private static function packageInstalled(string $id, string $base): bool
    {
        for ($dir = rtrim($base, '/\\'); ; $dir = $parent) {
            if (is_file($dir . '/node_modules/' . $id . '/package.json')) {
                return true;
            }
            $parent = dirname($dir);
            if ($parent === $dir) {
                return false;
            }
        }
    }

    private function nodeUsable(): bool
    {
        return empty($this->options['safe'])
            && ($this->options['allowNode'] ?? true) !== false
            && ($this->options['node'] ?? null) !== false
            && NodeBridge::isAvailable($this->options['node'] ?? null);
    }

    private function loaded(string $real): void
    {
        if ($this->onLoad !== null) {
            ($this->onLoad)($real);
        }
    }
}
