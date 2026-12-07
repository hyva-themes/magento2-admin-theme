<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\CompilerInterface;
use Hyva\TwPhp\CompileException;
use Hyva\TwPhp\V4\Port\Scan\Extractor;
use Hyva\TwPhp\V4\Port\Scan\Scanner;
use Hyva\TwPhp\V4\Port\Optimizer;

/**
 * Tailwind CSS 4 compiler: the pipeline of `@tailwindcss/cli` in PHP — resolve `@import`s, compile the stylesheet,
 * detect candidates in the sources (`@source`, `source(…)`, automatic detection), generate, flatten (the Lightning CSS
 * stand-in) and optionally minify.
 *
 * Options (array, all optional):
 *  - `base`      directory that `@source` patterns and automatic source detection are relative to (default: cwd)
 *  - `input`     path of the entry stylesheet (used by {@see build()} when no CSS string is given)
 *  - `css`       entry stylesheet as a string
 *  - `optimize`  bool, default true: flatten nesting etc. like the CLI's Lightning CSS pass
 *  - `roots`     extra directories stylesheets may be imported from (only enforced with `confineImports`)
 *  - `confineImports` bool, default false: only import files inside the base/roots directories (the entry stylesheet
 *                 is trusted input like a config file; turn this on when it is not). Also confines the scanned `@source` /
 *                 `source(...)` roots (every brace expansion is checked) and implies `followLinks => false` for scanning:
 *                 symbolic links inside a source are not followed, so symlinked files and directories are not scanned
 *  - `preflight` bool, default true: false leaves out Tailwind's CSS reset (the bundled `preflight.css`, imported by
 *                 `@import "tailwindcss"` and `@import "tailwindcss/preflight"`), e.g. for CSS that is added to a page that
 *                 already has one. Applies to stylesheets the filesystem loader reads; a `stylesheetProvider` that
 *                 supplies the preflight itself is not filtered
 *  - `stylesheetProvider` {@see StylesheetProvider}: supplies (pre-parsed) stylesheets for `@import` before the
 *                 filesystem loader; null results fall back to it. Cache invalidation is the provider's duty. It never
 *                 widens `confineImports`: a result needs a `path` inside the allowed directories then
 *  - `cacheDir`  cache directory for per-file candidate sets
 *  - `loadModule` callable(string $id, string $base, string $hint): array{path,base,module} for `@plugin`/`@config`
 *                 (default: {@see ModuleLoader}: PHP files returning a plugin callable / config array, JSON configs, and
 *                 JavaScript/TypeScript modules and npm packages through the Node bridge)
 *  - `node`       true|string|false: Node.js for JavaScript/TypeScript plugins and configs. Default (unset): used
 *                 automatically when an id resolves to JavaScript/TypeScript and Node is found (`TWPHP_NODE`, PATH);
 *                 a string is the path of the executable; false disables it
 *  - `allowNode`  bool, default true: false refuses to execute JavaScript at all
 *  - `safe`       bool, default false: data only: refuse PHP and JavaScript modules (JSON configs and `plugins` only)
 *  - `plugins`    array id => plugin: PHP plugins for `@plugin "<id>"` (a callable, a `Plugin::create()` array, or a
 *                 `Hyva\TwPhp\Plugin\PluginInterface` such as `new \Hyva\TwPhp\TailwindPlugins\Typography()`)
 *  - `nativePlugins` 'auto' (default) | true | false: the PHP ports of @tailwindcss/forms|typography|aspect-ratio|
 *                 container-queries and tailwindcss-animate answer `@plugin "<npm name>"`: 'auto' only when Node
 *                 cannot be used or the package is not in a `node_modules` of the base or a parent, true always,
 *                 false never
 *  - `nodeTimeout` / `nodeTotalTimeout` seconds a single wait for Node / the whole bridge session may take (30 / 300);
 *                 `nodeMaxMessage` bytes of a single message from Node (default 64 MiB)
 *
 * SECURITY: `@plugin`/`@config` execute PHP or JavaScript with the privileges of this process: only compile stylesheets and
 * configs you trust (never one derived from content files). With `confineImports` the module must also lie inside the
 * base/roots directories; with `safe` nothing is executed. See SECURITY.md.
 *  - `polyfills` Polyfills flags (default ALL)
 *  - `htmlSafe`  bool, default true: escape `<` so the CSS can be embedded in HTML (see {@see HtmlSafe})
 *  - `maxCandidateLength` int, default 4096: longer candidates are ignored (0 = no limit)
 *  - `followLinks` bool, default true (like Oxide): follow symbolic links while scanning sources (always false with `confineImports`)
 *  - `allowRemoteUrls` bool, default true: false also drops candidates whose CSS loads from another host (`url(https://...)`,
 *                 `url(//host/...)`, `@import url(...)` in a class); same-origin and relative URLs and `data:image/...` stay. Use it
 *                 for content that must not make browsers fetch anything. Independent of this option, `javascript:`,
 *                 `expression()`, `-moz-binding`, `behavior:`, `@import`, `data:text/html` and friends are never generated
 *  - `limits`     array of resource caps, see {@see EngineLimits} (`maxCandidates` 50000, `maxCssBytes` 5 MiB, `maxNesting` 64,
 *                 `maxSeconds` 60, `maxOutputBytes` 32 MiB; also accepted as top-level options). Exceeding one throws a
 *                 {@see CompileException}; the process never runs into a PHP out-of-memory fatal because of them
 */
final class Compiler implements CompilerInterface
{
    /** Default of the `maxCandidateLength` option (bytes). */
    public const MAX_CANDIDATE_LENGTH = 4096;

    /** @var array<string,mixed> */
    private $options;
    /** @var string */
    private $cwd;
    /** @var array<string,float> milliseconds per phase of the last build (compile, scan, generate, optimize) */
    public $timings = [];
    /** @var list<string> stylesheets and modules that were loaded */
    public $dependencies = [];
    /** @var list<string> content files that were scanned (for watch mode) */
    public $files = [];

    /**
     * @param array<string,mixed>|string|null $config options array, or the path of the entry stylesheet
     */
    public function __construct($config = null, ?string $cwd = null)
    {
        if (is_string($config)) {
            $config = ['input' => $config];
        }
        $this->options = is_array($config) ? $config : [];
        $this->cwd = $cwd ?? (isset($this->options['base']) ? (string) $this->options['base'] : (string) getcwd());
    }

    public function build(?string $css = null, ?iterable $classes = null, bool $minify = false): string
    {
        return $this->withBudget(function () use ($css, $classes, $minify): string {
            return $this->doBuild($css, $classes, $minify);
        });
    }

    /**
     * Runs one request with its resource budget (the clock starts here, or at the extraction of {@see fromHtml()}) and the
     * parser's nesting cap; both are restored afterwards.
     *
     * @param callable():string $run
     */
    private function withBudget(callable $run): string
    {
        $owned = $this->budget === null;
        if ($owned) {
            $this->budget = new Budget(EngineLimits::from($this->options));
        }
        $previousDepth = CssParser::$maxDepth;
        CssParser::$maxDepth = $this->budget->limits->maxNesting;
        try {
            return $run();
        } finally {
            CssParser::$maxDepth = $previousDepth;
            if ($owned) {
                $this->budget = null;
            }
        }
    }

    /** @param iterable<mixed>|null $classes */
    private function doBuild(?string $css, ?iterable $classes, bool $minify): string
    {
        $limits = $this->budget->limits;
        $input = $this->options['input'] ?? null;
        if ($css === null) {
            $css = $this->options['css'] ?? null;
        }
        if ($css === null && $input !== null) {
            $real = realpath((string) $input);
            $css = $real !== false ? @file_get_contents($real) : false;
            if ($css === false) {
                throw new CompileException("Cannot read input file $input.");
            }
        }
        $css = $css ?? '@import "tailwindcss";';
        if (strlen($css) > $limits->maxCssBytes) {
            throw new CompileException('CSS input is too large (limits.maxCssBytes = ' . $limits->maxCssBytes . ').');
        }
        $base = $input !== null && realpath((string) $input) !== false ? dirname((string) realpath((string) $input)) : $this->cwd;

        $t0 = microtime(true);
        $this->timings = [];
        $this->dependencies = [];
        $deps = &$this->dependencies;
        $roots = array_merge([$this->cwd, $base], $this->options['roots'] ?? []);
        $this->closeModules();
        $modules = $this->moduleLoader($base, $roots);
        $confine = !empty($this->options['confineImports']);
        $loader = new StylesheetLoader($roots, static function (string $path) use (&$deps): void {
            $deps[] = $path;
        }, $limits->maxCssBytes, $confine, ($this->options['preflight'] ?? true) !== false);
        $loadStylesheet = $loader->callable();
        $this->sourceGuard = $confine ? [$loader, 'isAllowedPath'] : null;
        $provider = $this->options['stylesheetProvider'] ?? null;
        if ($provider !== null) {
            if (!$provider instanceof StylesheetProvider) {
                throw new \InvalidArgumentException('The `stylesheetProvider` option must implement ' . StylesheetProvider::class . '.');
            }
            $loadStylesheet = (new ProvidedStylesheets($provider, $loadStylesheet, $confine ? [$loader, 'isAllowedPath'] : null, static function (string $path) use (&$deps): void {
                $deps[] = $path;
            }))->callable();
        }

        try {
            $compiler = Engine::compile($css, [
                'base' => $base,
                'from' => isset($this->options['sourceMap']) ? ($input ?? 'stdin.css') : null,
                'polyfills' => $this->options['polyfills'] ?? Polyfills::ALL,
                'loadStylesheet' => $loadStylesheet,
                'loadModule' => $this->options['loadModule'] ?? [$modules, 'load'],
                'budget' => $this->budget,
                // candidates come from content: rules with script-capable values are dropped (F-04, see CssSafety)
                'untrustedCandidates' => true,
                'allowRemoteUrls' => ($this->options['allowRemoteUrls'] ?? true) !== false,
            ]);
        } catch (\Throwable $e) {
            $this->closeModules();
            throw new CompileException($e->getMessage(), 0, $e);
        }

        try {
            return $this->generate($compiler, $classes, $minify, $t0);
        } finally {
            // one Node process per compile: plugin callbacks may run until the CSS is generated
            $this->closeModules();
        }
    }

    /** @param iterable<mixed>|null $classes */
    private function generate(CompileResult $compiler, ?iterable $classes, bool $minify, float $t0): string
    {
        $this->timings['compile'] = (microtime(true) - $t0) * 1000;
        $t1 = microtime(true);
        $candidates = [];
        if ($classes !== null) {
            foreach ($classes as $c) {
                $candidates[] = (string) $c;
            }
        } else {
            $candidates = $this->scan($compiler, $this->cwd);
        }

        // SECURITY (CWE-400): candidates come from untrusted content. The cost of one candidate grows faster than its
        // length (`hover:` x 2000 prints 8 MB of CSS, `not-` x 2000 takes 15 s, 20000 variants exhaust memory), so overlong
        // ones are dropped like the Tailwind 3 engine does (`maxCandidateLength`, default 4096 bytes; 0 = no limit).
        $max = (int) ($this->options['maxCandidateLength'] ?? self::MAX_CANDIDATE_LENGTH);
        if ($max > 0) {
            $candidates = array_values(array_filter($candidates, static function (string $c) use ($max): bool {
                return strlen($c) <= $max;
            }));
        }
        $this->timings['scan'] = (microtime(true) - $t1) * 1000;
        $this->budget->check();
        $t2 = microtime(true);
        try {
            $out = $compiler->build($candidates);
            $this->timings['generate'] = (microtime(true) - $t2) * 1000;
            $t3 = microtime(true);
            if (($this->options['optimize'] ?? true) !== false) {
                $out = AstUtil::toCss(Optimizer::optimize($compiler->ast()));
            }
            $this->timings['optimize'] = (microtime(true) - $t3) * 1000;
        } catch (\Throwable $e) {
            throw new CompileException($e->getMessage(), 0, $e);
        }

        if (strlen($out) > $this->budget->limits->maxOutputBytes) {
            throw new CompileException('Generated CSS is too large (limits.maxOutputBytes = ' . $this->budget->limits->maxOutputBytes . ').');
        }
        $out = $minify ? self::minify($out) : $out;

        // class names and values come from untrusted content files: never print a raw `</style>`
        return ($this->options['htmlSafe'] ?? true) === false ? $out : HtmlSafe::css($out);
    }

    public function utilities(iterable $classes, bool $minify = false): string
    {
        return $this->build('@import "tailwindcss";', $classes, $minify);
    }

    public function fromHtml(string $html, bool $minify = false, ?string $input = null): string
    {
        return $this->withBudget(function () use ($html, $minify, $input): string {
            return $this->doBuild($input ?? '@import "tailwindcss";', Extractor::extract($html, 'html', $this->budget->deadline()), $minify);
        });
    }

    /** @return list<string> */
    private function scan(CompileResult $compiler, string $base): array
    {
        $root = $compiler->root();
        if ($root === 'none') {
            $sources = [];
        } elseif ($root === null) {
            // no root specified: use the base directory
            $sources = [['base' => $base, 'pattern' => '**/*', 'negated' => false]];
        } else {
            $sources = [['base' => (string) $root['base'], 'pattern' => (string) $root['pattern'], 'negated' => false]];
        }
        foreach ($compiler->sources() as $s) {
            $sources[] = ['base' => (string) $s['base'], 'pattern' => (string) $s['pattern'], 'negated' => (bool) $s['negated']];
        }

        // F-06: `confineImports` also confines the directories that are scanned (`@source`, `source(...)`); links are not followed then
        $guard = $this->sourceGuard;
        if ($guard !== null) {
            foreach ($sources as $s) {
                if (!$s['negated']) {
                    $this->assertSourceConfined($s['base'], $s['pattern'], $guard);
                }
            }
        }
        $scanner = new Scanner($sources, ['cacheDir' => $this->options['cacheDir'] ?? null, 'deadline' => $this->budget->deadline(), 'followLinks' => $guard === null && ($this->options['followLinks'] ?? true) !== false]);
        $candidates = $scanner->scan();
        $this->files = $scanner->getFiles();
        return $candidates;
    }

    /**
     * The directory a `@source` pattern starts in (its static prefix, resolved through links) must be inside the allowed roots.
     *
     * @param callable(string):bool $guard
     */
    private function assertSourceConfined(string $base, string $pattern, callable $guard): void
    {
        if (strpos($pattern, "\0") !== false) {
            throw new CompileException("Refusing to scan '" . str_replace("\0", '', $pattern) . "': invalid pattern (confineImports).");
        }
        // the scanner expands braces later (Sources::toPrivate): every expansion is a source of its own
        $expansions = Port\Scan\Glob::expandBraces($pattern) ?? [$pattern];
        foreach ($expansions as $expanded) {
            $this->assertExpandedSourceConfined($base, $pattern, $expanded, $guard);
        }
    }

    /**
     * @param callable(string):bool $guard
     */
    private function assertExpandedSourceConfined(string $base, string $pattern, string $expanded, callable $guard): void
    {
        $path = Port\Scan\Sources::join($base, $expanded);
        $static = [];
        foreach (explode('/', $path) as $part) {
            if ($part !== '' && strpbrk($part, '*?[]{}!') !== false) {
                break;
            }
            $static[] = $part;
        }
        $dir = implode('/', $static);
        // the nearest existing ancestor decides (a pattern may name a directory that does not exist yet)
        for ($i = 0; $i < 4096; $i++) {
            $real = $dir === '' ? false : realpath($dir);
            if ($real !== false) {
                if ($guard(is_dir($real) ? $real : dirname($real))) {
                    return;
                }
                break;
            }
            $parent = dirname($dir);
            if ($parent === $dir) {
                break;
            }
            $dir = $parent;
        }
        throw new CompileException("Refusing to scan '$pattern': it resolves outside the allowed directories (confineImports).");
    }

    /** @var Bridge\ModuleLoader|null */
    private $modules;
    /** @var Budget|null the caps and clock of the request in progress */
    private $budget;
    /** @var (callable(string):bool)|null with `confineImports`: whether a real directory may be scanned */
    private $sourceGuard;

    /**
     * @param list<string> $roots
     */
    private function moduleLoader(string $base, array $roots): Bridge\ModuleLoader
    {
        $deps = &$this->dependencies;
        return $this->modules = new Bridge\ModuleLoader($this->options, $roots, $base, static function (string $path) use (&$deps): void {
            $deps[] = $path;
        });
    }

    private function closeModules(): void
    {
        if ($this->modules !== null) {
            $this->modules->close();
            $this->modules = null;
        }
    }

    /**
     * Default `@plugin` / `@config` loader (see {@see Bridge\ModuleLoader}): PHP files returning a plugin or a config, JSON
     * configs, registered/native PHP plugins, and JavaScript/TypeScript through Node. The Node process lives until the
     * next {@see build()} or until this compiler is destroyed.
     *
     * @return array{path:string,base:string,module:mixed}
     */
    public function loadModule(string $id, string $base, string $hint): array
    {
        if ($this->modules === null) {
            $this->moduleLoader($base, [$this->cwd, $base]);
        }
        return $this->modules->load($id, $base, $hint);
    }

    public function __destruct()
    {
        $this->closeModules();
    }

    /** Minifies CSS (whitespace, comments, trailing semicolons). */
    public static function minify(string $css): string
    {
        return \Hyva\TwPhp\Css\Printer::print(\Hyva\TwPhp\Css\Parser::parse($css), true);
    }
}
