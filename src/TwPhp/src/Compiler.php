<?php

declare(strict_types=1);

namespace Hyva\TwPhp;

use Hyva\TwPhp\Css\AtRule;
use Hyva\TwPhp\Css\Decl;
use Hyva\TwPhp\V3\Css\Functions;
use Hyva\TwPhp\V3\Css\Imports;
use Hyva\TwPhp\V3\Css\Nesting;
use Hyva\TwPhp\Css\Node;
use Hyva\TwPhp\Css\Parser;
use Hyva\TwPhp\V3\Css\Prefixer;
use Hyva\TwPhp\Css\Printer;
use Hyva\TwPhp\Css\Rule;
use Hyva\TwPhp\V3\Engine\Apply;
use Hyva\TwPhp\V3\Engine\CandidateCache;
use Hyva\TwPhp\V3\Engine\Finalize;
use Hyva\TwPhp\V3\Engine\GenRule;
use Hyva\TwPhp\V3\Engine\Generator;
use Hyva\TwPhp\V3\Engine\Introspection;
use Hyva\TwPhp\V3\Engine\Registry;
use Hyva\TwPhp\V3\Engine\Scanner;
use Hyva\TwPhp\V3\Plugin\CorePlugins;
use Hyva\TwPhp\V3\Plugin\CoreVariants;
use Hyva\TwPhp\Plugin\PluginApi;
use Hyva\TwPhp\Util\SafeCacheIo;
use Hyva\TwPhp\V3\Config;

/**
 * JIT CSS compiler compatible with Tailwind CSS v3 syntax (independent; not affiliated with Tailwind Labs).
 *
 *   $tw = new Compiler('tailwind.config.php');
 *   echo $tw->build(file_get_contents('input.css'));          // scans `content` globs
 *   echo $tw->fromHtml($html);                                 // classes found in a string
 *   echo $tw->utilities(['p-4', 'md:hover:bg-red-500/50']);    // explicit class list
 */
final class Compiler implements CompilerInterface
{
    /** Byte budget of one finished-build cache file (`o_*.css`); a bigger build is not cached, a bigger file is ignored. */
    public const MAX_OUTPUT_CACHE_BYTES = 33554432;
    /** Part of every `o_*.css` key: raise it with any release that changes the generated CSS or what is refused (builds cached by an older release are then not served). */
    private const OUTPUT_CACHE_VERSION = 'o2';
    public const DEFAULT_INPUT = "@tailwind base;\n@tailwind components;\n@tailwind utilities;\n";

    /**
     * @readonly
     */
    public Config $config;
    private Registry $registry;
    /** @var array<string,float> milliseconds per phase of the last build (filled when `profile` is on) */
    public array $timings = [];
    public bool $profile = false;
    private ?string $cacheDir = null;
    /** Extra cache-key material for configs not loaded from a file (plugins/closures can't be fingerprinted). */
    public ?string $cacheSalt = null;
    /** @var list<Node>|null */
    private static ?array $preflight = null;

    /** @var bool true while buildFile() runs (the CLI pipeline defaults) */
    private $fileMode = false;

    /** @param array<string,mixed>|string|Config|null $config array, path to a config file, or resolved Config */
    public function __construct($config = null, ?string $cwd = null)
    {
        switch (true) {
            case $config instanceof Config:
                $this->config = $config;
                break;
            case is_string($config):
                $this->config = Config::load($config, $cwd);
                break;
            default:
                $this->config = Config::resolve($config ?? [], $cwd);
                break;
        }
        $this->registry = new Registry();
        $theme = $this->config->theme;
        CorePlugins::register($this->registry, $theme, $this->config);
        // Variant order = Tailwind's: core "before" variants, user plugins, core "after" variants.
        CoreVariants::registerBefore($this->registry, $theme, $this->config);
        $api = new PluginApi($this->registry, $theme, $this->config);
        foreach ($this->config->plugins as $plugin) {
            ($plugin['handler'])($api);
        }
        CoreVariants::registerAfter($this->registry, $theme, $this->config);
    }

    /** Enable on-disk caching of per-file candidate sets and finished builds.
     * @return static */
    public function setCacheDir(?string $dir)
    {
        $this->cacheDir = $dir;
        if ($dir !== null && !is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        return $this;
    }

    /**
     * Every class name the configured utilities can generate (no variants, no arbitrary values).
     * Useful for editor autocomplete and for pattern safelists.
     *
     * @return list<string>
     */
    public function allClassNames(): array
    {
        return (new Generator($this->registry, $this->config))->allClassNames();
    }

    /**
     * Every class the configuration can generate (without variants).
     *
     * @return list<string|array{0:string,1:array{modifiers:list<string>}}>
     */
    public function getClassList(bool $includeMetadata = false): array
    {
        return (new Introspection($this->registry, $this->config))->classList($includeMetadata);
    }

    /**
     * Position of each class in the generated stylesheet (null when it generates nothing); what class sorters use.
     *
     * @param list<string> $classes
     * @return list<array{0:string,1:?int}>
     */
    public function getClassOrder(array $classes): array
    {
        return (new Introspection($this->registry, $this->config))->classOrder($classes, new Generator(clone $this->registry, $this->config));
    }

    /**
     * Available variants with the selectors they produce.
     *
     * @return list<array{name:string,isArbitrary:bool,values:list<string>,hasDash:bool,selectors:\Closure}>
     */
    public function getVariants(): array
    {
        return (new Introspection($this->registry, $this->config))->variants(new Generator(clone $this->registry, $this->config));
    }

    public function scanner(): Scanner
    {
        return new Scanner($this->config, $this->cacheDir);
    }

    /** Build CSS for a standalone class list: base + components + utilities. */
    public function utilities(iterable $classes, bool $minify = false): string
    {
        return $this->build(self::DEFAULT_INPUT, $classes, $minify);
    }

    /** Build CSS for the classes found in an HTML/template string. */
    public function fromHtml(string $html, bool $minify = false, ?string $input = null): string
    {
        return $this->build($input ?? self::DEFAULT_INPUT, $this->scanner()->extractFrom($html), $minify);
    }

    /**
     * Build from an input CSS file, inlining its `@import`s (confined to the project directory and `$roots`).
     *
     * @param list<string> $roots extra directories imports may read from
     * @param iterable<string>|null $classes
     */
    public function buildFile(string $path, ?iterable $classes = null, bool $minify = false, array $roots = []): string
    {
        $real = realpath($path);
        $css = $real !== false ? @file_get_contents($real) : false;
        if ($css === false) {
            throw new CompileException("Cannot read input file $path.");
        }
        $imports = new Imports(array_merge([$this->config->cwd, dirname($real)], $roots), $this->config->limits);
        $css = $imports->inline($css, $real);
        if ($this->config->nesting !== false) {
            // the CLI pipeline flattens nesting (tailwindcss/nesting) before Tailwind runs
            $css = Printer::print(Nesting::flatten(Parser::parse($css)));
        }
        $this->fileMode = true;
        try {
            return $this->build($css, $classes, $minify);
        } finally {
            $this->fileMode = false;
        }
    }

    private function prefixing(): bool
    {
        return $this->config->autoprefixer ?? $this->fileMode;
    }

    /**
     * @param iterable<string>|null $classes explicit candidates; null = scan the `content` config
     */
    public function build(?string $css = null, ?iterable $classes = null, bool $minify = false): string
    {
        $css = $css ?? self::DEFAULT_INPUT;
        if (strlen($css) > $this->config->limits->maxCssBytes) {
            throw new CompileException('CSS input is too large.');
        }

        // ---- candidates
        $set = [];
        if ($classes !== null) {
            foreach ($classes as $c) {
                $set[(string)$c] = true;
            }
        } else {
            $set = $this->scanner()->scan();
        }

        $reg = clone $this->registry;
        $gen = new Generator($reg, $this->config);
        $sep = $this->config->separator;
        foreach ($gen->safelistCandidates($this->config->safelist) as $c) {
            $set[$c] = true;
        }
        foreach ($this->config->blocklist as $b) {
            unset($set[$b]);
        }
        if (count($set) > $this->config->limits->maxCandidates) {
            $set = array_slice($set, 0, $this->config->limits->maxCandidates, true);
        }
        $cands = array_map('strval', array_keys($set));
        sort($cands, SORT_STRING);

        $cacheFile = $this->outputCacheFile($css, $cands, $minify);
        if ($cacheFile !== null) {
            $cached = SafeCacheIo::read($cacheFile, self::MAX_OUTPUT_CACHE_BYTES);
            // SECURITY (A08, CWE-345): the printer never emits `<`; a cached build that contains one was not written by
            // us (poisoned cache directory): ignore it and rebuild instead of serving a `</style>` breakout.
            if (is_string($cached) && strpos($cached, '<') === false) {
                return $cached;
            }
        }

        $out = $this->compile($css, $cands, $reg, $minify);

        if ($cacheFile !== null) {
            SafeCacheIo::write($cacheFile, $out, self::MAX_OUTPUT_CACHE_BYTES);
        }
        return $out;
    }

    /** Stable identity of the configuration, or null when it contains code that cannot be fingerprinted. */
    public function fingerprint(): ?string
    {
        return $this->config->bridge !== null ? null : ($this->config->fingerprint() ?? $this->cacheSalt);
    }

    public function maxCandidateLength(): int
    {
        return $this->config->limits->maxCandidateLength;
    }

    /** Per-candidate cache for rebuilds (watch mode, live mode, CI with a persisted cache directory). */
    private function candidateCache(string $css): ?CandidateCache
    {
        if ($this->cacheDir === null || $this->config->bridge !== null) {
            return null; // JavaScript callbacks can't be fingerprinted
        }
        $fp = $this->config->fingerprint() ?? $this->cacheSalt;
        return $fp === null ? null : new CandidateCache($this->cacheDir, md5($fp . '|' . md5($css)));
    }

    private function outputCacheFile(string $css, array $cands, bool $minify): ?string
    {
        if ($this->cacheDir === null) {
            return null;
        }
        $fp = $this->config->fingerprint() ?? $this->cacheSalt;
        if ($fp === null) {
            return null;
        }
        // sha256: the candidate list is attacker-influenced, an MD5 collision would let two candidate sets share an entry
        return $this->cacheDir . '/o_' . hash('sha256', self::OUTPUT_CACHE_VERSION . '|' . $fp . '|' . hash('sha256', $css) . '|' . hash('sha256', implode("\0", $cands)) . ($minify ? 'm' : '') . ($this->prefixing() ? 'p' : '')) . '.css';
    }

    /** @param list<string> $cands */
    private function compile(string $css, array $cands, Registry $reg, bool $minify): string
    {
        $functions = new Functions($this->config->theme);
        $t = $this->profile ? hrtime(true) : 0;
        $mark = function (string $phase) use (&$t): void {
            if ($this->profile) {
                $now = hrtime(true);
                $this->timings[$phase] = ($this->timings[$phase] ?? 0.0) + ($now - $t) / 1e6;
                $t = $now;
            }
        };
        $nodes = Apply::partition($this->config->nesting === true ? Nesting::flatten(Parser::parse($css)) : Parser::parse($css));
        $directives = $this->normalizeDirectives($nodes);
        // Legacy `@responsive` / `@variants` at the top level are `@layer utilities`; nested ones are flattened.
        foreach ($nodes as $n) {
            if ($n instanceof AtRule && in_array($n->name, ['responsive', 'variants'], true)) {
                $n->name = 'layer';
                $n->params = 'utilities';
            }
        }
        $nodes = self::flattenVariantAtRules($nodes);

        // ---- @layer blocks from the input CSS
        $nodes = $this->extractLayers($nodes, $reg);

        $mark('parse');
        // ---- generate
        $gen = new Generator($reg, $this->config);
        $rules = [Registry::BASE => [], Registry::COMPONENTS => [], Registry::UTILITIES => [], Registry::VARIANTS => []];
        $cache = $this->candidateCache($css);
        foreach ($cands as $c) {
            $res = null;
            if ($cache !== null) {
                $hit = $cache->get($c);
                if ($hit !== null) {
                    $res = $hit === false ? [] : $hit;
                }
            }
            if ($res === null) {
                $res = $gen->generate($c);
                if ($cache !== null && $gen->cacheable) {
                    $cache->put($c, $res);
                }
            }
            foreach ($res as $r) {
                $rules[$r->layer][] = $r;
            }
        }
        if ($cache !== null) {
            $cache->flush();
        }

        $mark('generate');
        $gen->remapArbitraryVariants(array_merge(...array_values($rules)));
        // Rules without class selectors (@keyframes, element selectors…) are always emitted.
        foreach ($reg->universal as $u) {
            $rules[$u['layer']][] = new GenRule(
                $u['layer'],
                $u['layer'],
                [],
                $u['order'],
                '*',
                array_map(static fn(Node $n) => clone $n, $u['nodes']),
                $u['group'] !== null ? [$u['group']] : [],
            );
        }
        $sections = [];
        $groups = [];
        $hasVariantsDirective = isset($directives['variants']);
        // Variant rules (components first, then utilities) go where `@tailwind variants` is,
        // or at the very end of the stylesheet when there is no such directive (like Tailwind).
        foreach ([Registry::BASE, Registry::COMPONENTS, Registry::UTILITIES, Registry::VARIANTS] as $layer) {
            GenRule::sortAll($rules[$layer]);
            if ($layer === Registry::VARIANTS) {
                // Like Tailwind: variants of components/utilities are only emitted when that layer directive exists.
                $rules[$layer] = array_values(array_filter($rules[$layer], static function (GenRule $r) use ($directives): bool {
                    if ($r->parentLayer === Registry::COMPONENTS) {
                        return isset($directives['components']);
                    }
                    if ($r->parentLayer === Registry::UTILITIES) {
                        return isset($directives['utilities']);
                    }
                    return true;
                }));
            }
            $list = [];
            $seenSource = [];
            foreach ($rules[$layer] as $r) {
                if ($r->sourceId !== null) {
                    // one registered rule found through several of its classes is emitted once
                    if (isset($seenSource[$r->sourceId])) {
                        continue;
                    }
                    $seenSource[$r->sourceId] = true;
                }
                foreach ($r->groups as $g) {
                    $groups[$g] = true;
                }
                foreach ($r->nodes as $n) {
                    $list[] = $n;
                }
            }
            $sections[$layer] = $layer === Registry::BASE ? $list : self::tag(self::tidy($list), $layer === Registry::COMPONENTS ? 'components' : ($layer === Registry::UTILITIES ? 'utilities' : 'variants'));
        }

        if (isset($directives['utilities']) && $rules[Registry::UTILITIES] === []) {
            $hasUtilityVariants = false;
            foreach ($rules[Registry::VARIANTS] as $r) {
                $hasUtilityVariants = $hasUtilityVariants || $r->parentLayer === Registry::UTILITIES;
            }
            if (!$hasUtilityVariants) {
                $this->config->warn('content-problems', [
                    'No utility classes were detected in your source files. If this is unexpected, double-check the `content` option in your Tailwind CSS configuration.',
                    'https://tailwindcss.com/docs/content-configuration',
                ]);
            }
        }

        $mark('sections');
        // ---- assemble
        // `@tailwind <layer>` is replaced wherever it is (Tailwind walks every at-rule): also inside `@media` and friends
        $expand = function (array $list) use (&$expand, $sections, $reg, $functions): array {
            $final = [];
            foreach ($list as $n) {
                if ($n instanceof AtRule && $n->name === 'tailwind' && $n->nodes === null) {
                    switch (trim($n->params)) {
                        case 'base':
                            foreach ($this->baseSection($reg, $functions, $sections[Registry::BASE]) as $b) {
                                $final[] = $b;
                            }
                            break;
                        case 'components':
                            foreach ($sections[Registry::COMPONENTS] as $b) {
                                $final[] = $b;
                            }
                            break;
                        case 'utilities':
                            foreach ($sections[Registry::UTILITIES] as $b) {
                                $final[] = $b;
                            }
                            break;
                        case 'variants':
                            foreach ($sections[Registry::VARIANTS] as $b) {
                                $final[] = $b;
                            }
                            break;
                    }
                    continue;
                }
                if ($n instanceof AtRule && in_array($n->name, ['config', 'responsive'], true)) {
                    if ($n->nodes !== null) {
                        foreach ($n->nodes as $c) {
                            $final[] = $c;
                        }
                    }
                    continue;
                }
                if ($n instanceof AtRule && $n->nodes !== null) {
                    $n->nodes = $expand($n->nodes);
                }
                $final[] = $n;
            }
            return $final;
        };
        $final = $expand($nodes);
        if (!$hasVariantsDirective) {
            foreach ($sections[Registry::VARIANTS] as $b) {
                $final[] = $b;
            }
        }
        $mark('assemble');
        $final = (new Apply($gen, $this->config))->process($final);
        $mark('apply');
        $functions->process($final);
        $this->substituteScreens($final);
        $mark('functions');
        $final = Finalize::resolveDefaults(self::dedupeKeyframes($final), $this->config->flag('optimizeUniversalDefaults'));
        $final = Finalize::collapseAdjacent($final);
        Finalize::collapseDuplicates($final);
        if ($this->prefixing()) {
            $final = Prefixer::apply($final);
        }
        $mark('finalize');
        $printed = Printer::print($final, $minify);
        $mark('print');
        return $printed;
    }

    /**
     * Port of substituteScreenAtRules: `@screen md { … }` becomes `@media (min-width: …) { … }`.
     *
     * @param list<Node> $nodes
     */
    private function substituteScreens(array $nodes): void
    {
        $screens = null;
        $walk = function (array $list) use (&$walk, &$screens): void {
            foreach ($list as $n) {
                if (!($n instanceof AtRule || $n instanceof Rule)) {
                    continue;
                }
                if ($n instanceof AtRule && $n->name === 'screen') {
                    $screens ??= \Hyva\TwPhp\Util\Screens::normalize($this->config->theme->get('screens', []));
                    $found = null;
                    foreach ($screens as $s) {
                        if ($s['name'] === $n->params) {
                            $found = $s;
                            break;
                        }
                    }
                    if ($found === null) {
                        throw new CompileException("No `{$n->params}` screen found.");
                    }
                    $n->name = 'media';
                    $n->params = $found['query'];
                }
                if ($n instanceof Rule || $n->nodes !== null) {
                    $walk($n->nodes);
                }
            }
        };
        $walk($nodes);
    }

    /**
     * Marks top-level nodes as generated by Tailwind (`@apply` ignores them when looking up the user's own CSS).
     *
     * @param list<Node> $nodes
     * @return list<Node>
     */
    private static function tag(array $nodes, string $layer): array
    {
        foreach ($nodes as $n) {
            $n->twLayer = $layer;
        }
        return $nodes;
    }

    /**
     * Port of extractVariantAtRules(): `@responsive` / `@variants` inside `@layer` are replaced by their children.
     *
     * @param list<Node> $nodes
     * @return list<Node>
     */
    private static function flattenVariantAtRules(array $nodes): array
    {
        $out = [];
        foreach ($nodes as $n) {
            if ($n instanceof AtRule && $n->nodes !== null) {
                $n->nodes = self::flattenVariantAtRules($n->nodes);
                if ($n->name !== 'layer' && in_array($n->name, ['responsive', 'variants'], true)) {
                    foreach ($n->nodes as $c) {
                        $out[] = $c;
                    }
                    continue;
                }
            }
            $out[] = $n;
        }
        return $out;
    }

    /**
     * Port of normalizeTailwindDirectives: legacy `@import "tailwindcss/…"`, `@tailwind screens`, and the errors for
     * layer directives without their matching `@tailwind` directive.
     *
     * @param list<Node> $nodes
     * @return array<string,true> the `@tailwind` directives present
     */
    private function normalizeDirectives(array $nodes): array
    {
        $tw = [];
        $layerRules = [];
        $imports = [
            'tailwindcss/base' => 'base', 'tailwindcss/components' => 'components', 'tailwindcss/utilities' => 'utilities',
            'tailwindcss/screens' => 'variants', 'tailwindcss/variants' => 'variants',
        ];
        $walk = function (array $list) use (&$walk, &$tw, &$layerRules, $imports): void {
            foreach ($list as $n) {
                if (!$n instanceof AtRule) {
                    if ($n instanceof Rule) {
                        $walk($n->nodes);
                    }
                    continue;
                }
                if ($n->name === 'import' && preg_match('/^(["\'])(tailwindcss\/[a-z]+)\1$/', $n->params, $m) && isset($imports[$m[2]])) {
                    $n->name = 'tailwind';
                    $n->params = $imports[$m[2]];
                }
                if ($n->name === 'tailwind') {
                    if ($n->params === 'screens') {
                        $n->params = 'variants';
                    }
                    $tw[$n->params] = true;
                }
                if (in_array($n->name, ['layer', 'responsive', 'variants'], true)) {
                    if ($n->name !== 'layer') {
                        $this->config->warn($n->name . '-at-rule-deprecated', [
                            "The `@{$n->name}` directive has been deprecated in Tailwind CSS v3.0.",
                            'Use `@layer utilities` or `@layer components` instead.',
                            'https://tailwindcss.com/docs/upgrade-guide#replace-variants-with-layer',
                        ]);
                    }
                    $layerRules[] = $n;
                }
                if ($n->nodes !== null) {
                    $walk($n->nodes);
                }
            }
        };
        $walk($nodes);
        if (!isset($tw['base']) || !isset($tw['components']) || !isset($tw['utilities'])) {
            foreach ($layerRules as $r) {
                if ($r->name === 'layer' && in_array($r->params, ['base', 'components', 'utilities'], true)) {
                    if (!isset($tw[$r->params])) {
                        throw new CompileException("`@layer {$r->params}` is used but no matching `@tailwind {$r->params}` directive is present.");
                    }
                } elseif ($r->name === 'responsive' && !isset($tw['utilities'])) {
                    throw new CompileException('`@responsive` is used but `@tailwind utilities` is missing.');
                } elseif ($r->name === 'variants' && !isset($tw['utilities'])) {
                    throw new CompileException('`@variants` is used but `@tailwind utilities` is missing.');
                }
            }
        }
        return $tw;
    }

    /**
     * Drop top-level @keyframes that are identical to an earlier one (Tailwind repeats them once per
     * variant block; one copy per name is equivalent and smaller).
     *
     * @param list<Node> $nodes
     * @return list<Node>
     */
    private static function dedupeKeyframes(array $nodes): array
    {
        $seen = [];
        $out = [];
        foreach ($nodes as $n) {
            if ($n instanceof AtRule && $n->nodes !== null && strpos($n->name, 'keyframes') !== false) {
                $sig = Printer::print([$n], true);
                if (isset($seen[$sig])) {
                    continue;
                }
                $seen[$sig] = true;
            }
            $out[] = $n;
        }
        return $out;
    }

    /**
     * @param list<Node> $nodes
     * @return list<Node>
     */
    private function extractLayers(array $nodes, Registry $reg): array
    {
        $out = [];
        foreach ($nodes as $n) {
            if ($n instanceof AtRule && $n->name === 'layer' && $n->nodes !== null) {
                $layer = trim($n->params);
                if ($layer === 'base' || $layer === 'components' || $layer === 'utilities') {
                    $id = $layer === 'base' ? Registry::BASE : ($layer === 'components' ? Registry::COMPONENTS : Registry::UTILITIES);
                    $reg->registerStaticNodes($n->nodes, $id, null, true, false, $layer === 'utilities');
                    continue;
                }
            }
            $out[] = $n;
        }
        return $out;
    }

    /**
     * @param list<Node> $generated base rules reachable by the used classes (and the class-less ones), in registration order
     * @return list<Node>
     */
    private function baseSection(Registry $reg, Functions $functions, array $generated): array
    {
        $nodes = [];
        // Variable defaults come first, then preflight (same as Tailwind).
        foreach ($reg->defaults as $group => $decls) {
            $universal = new AtRule('defaults', (string)$group, []);
            foreach ($decls as $k => $v) {
                $universal->nodes[] = new Decl($k, $v);
            }
            $nodes[] = $universal;
        }
        if ($this->config->coreEnabled('preflight')) {
            if (self::$preflight === null) {
                self::$preflight = Parser::parse((string)file_get_contents(__DIR__ . '/../resources/preflight.css'));
            }
            $pre = array_map(static fn(Node $n) => clone $n, self::$preflight);
            $functions->process($pre);
            foreach ($pre as $p) {
                $nodes[] = $p;
            }
        }
        foreach ($generated as $n) {
            $nodes[] = $n;
        }
        return self::tag($nodes, 'base');
    }

    /**
     * Drop duplicate @keyframes and merge adjacent identical at-rules (e.g. consecutive @media blocks).
     *
     * @param list<Node> $nodes
     * @return list<Node>
     */
    private static function tidy(array $nodes): array
    {
        $out = [];
        $seen = [];
        foreach ($nodes as $n) {
            if ($n instanceof AtRule && $n->nodes !== null) {
                if (strpos($n->name, 'keyframes') !== false) {
                    $key = $n->name . ' ' . $n->params;
                    if (isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;
                } elseif ($out !== []) {
                    $last = $out[count($out) - 1];
                    if ($last instanceof AtRule && $last->nodes !== null && $last->name === $n->name
                        && $last->params === $n->params && in_array($n->name, ['media', 'supports', 'container', 'layer'], true)) {
                        $last->nodes = array_merge($last->nodes, $n->nodes);
                        continue;
                    }
                }
            }
            $out[] = $n;
        }
        foreach ($out as $n) {
            if ($n instanceof AtRule && $n->nodes !== null && strpos($n->name, 'keyframes') === false) {
                $n->nodes = self::tidy($n->nodes);
            }
        }
        return $out;
    }
}
