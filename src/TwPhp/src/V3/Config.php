<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3;

use Closure;
use InvalidArgumentException;
use Hyva\TwPhp\Plugin\PluginApi;
use Hyva\TwPhp\Plugin\PluginInterface;
use Hyva\TwPhp\V3\Theme\DefaultTheme;
use Hyva\TwPhp\V3\Theme\Theme;
use Hyva\TwPhp\Limits;
use Hyva\TwPhp\Tailwind;

/**
 * Resolved Tailwind configuration (presets + plugin configs + user config merged).
 *
 * Config files are PHP files returning an array shaped like tailwind.config.js:
 *
 *   return [
 *     'content' => ['./templates/**\/*.{php,html}'],
 *     'theme' => ['extend' => ['colors' => ['brand' => '#ff0066']]],
 *     'plugins' => [fn(PluginApi $api) => ...],
 *   ];
 */
final class Config
{
    public string $cwd;
    /** @var list<mixed> */
    public array $content = [];
    public string $prefix = '';
    /**
     * @var bool|string
     */
    public $important = false;
    public string $separator = ':';
    /**
     * @var mixed
     */
    public $darkMode = 'media';
    /** @var list<string> enabled core plugins (Tailwind's resolved `corePlugins` list) */
    public array $corePlugins = self::CORE_PLUGINS;
    /** @var array<string,true> */
    private array $corePluginSet = [];
    /** @var list<string> core plugins switched off with withoutCorePlugin() (part of the fingerprint) */
    private array $disabledCorePlugins = [];
    /** @var list<mixed> */
    public array $safelist = [];
    /** Flatten nested rules in the input CSS (like `tailwindcss/nesting`). null = off for build(), on for buildFile(). */
    public ?bool $nesting = null;
    /** Add vendor prefixes like Autoprefixer's defaults. null = off for build(), on for buildFile(). */
    public ?bool $autoprefixer = null;
    /** @var list<string> */
    public array $blocklist = [];
    /** @var list<array{handler:Closure,config:array}> */
    public array $plugins = [];
    public Theme $theme;
    /** @var array<string,mixed> the merged raw config (for plugin config()) */
    public array $raw = [];
    public ?string $path = null;
    /** @var Limits */
    public $limits;
    /** @var mixed `future` flags (array or 'all') */
    public $future = [];
    /** @var mixed `experimental` flags (array or 'all') */
    public $experimental = [];

    /** Tailwind's core plugin names, in Tailwind's order (corePluginList). */
    public const CORE_PLUGINS = [
        'preflight', 'container', 'accessibility', 'pointerEvents', 'visibility', 'position', 'inset', 'isolation',
        'zIndex', 'order', 'gridColumn', 'gridColumnStart', 'gridColumnEnd', 'gridRow', 'gridRowStart', 'gridRowEnd',
        'float', 'clear', 'margin', 'boxSizing', 'lineClamp', 'display', 'aspectRatio', 'size', 'height',
        'maxHeight', 'minHeight', 'width', 'minWidth', 'maxWidth', 'flex', 'flexShrink', 'flexGrow', 'flexBasis',
        'tableLayout', 'captionSide', 'borderCollapse', 'borderSpacing', 'transformOrigin', 'translate', 'rotate',
        'skew', 'scale', 'transform', 'animation', 'cursor', 'touchAction', 'userSelect', 'resize', 'scrollSnapType',
        'scrollSnapAlign', 'scrollSnapStop', 'scrollMargin', 'scrollPadding', 'listStylePosition', 'listStyleType',
        'listStyleImage', 'appearance', 'columns', 'breakBefore', 'breakInside', 'breakAfter', 'gridAutoColumns',
        'gridAutoFlow', 'gridAutoRows', 'gridTemplateColumns', 'gridTemplateRows', 'flexDirection', 'flexWrap',
        'placeContent', 'placeItems', 'alignContent', 'alignItems', 'justifyContent', 'justifyItems', 'gap', 'space',
        'divideWidth', 'divideStyle', 'divideColor', 'divideOpacity', 'placeSelf', 'alignSelf', 'justifySelf',
        'overflow', 'overscrollBehavior', 'scrollBehavior', 'textOverflow', 'hyphens', 'whitespace', 'textWrap',
        'wordBreak', 'borderRadius', 'borderWidth', 'borderStyle', 'borderColor', 'borderOpacity', 'backgroundColor',
        'backgroundOpacity', 'backgroundImage', 'gradientColorStops', 'boxDecorationBreak', 'backgroundSize',
        'backgroundAttachment', 'backgroundClip', 'backgroundPosition', 'backgroundRepeat', 'backgroundOrigin',
        'fill', 'stroke', 'strokeWidth', 'objectFit', 'objectPosition', 'padding', 'textAlign', 'textIndent',
        'verticalAlign', 'fontFamily', 'fontSize', 'fontWeight', 'textTransform', 'fontStyle', 'fontVariantNumeric',
        'lineHeight', 'letterSpacing', 'textColor', 'textOpacity', 'textDecoration', 'textDecorationColor',
        'textDecorationStyle', 'textDecorationThickness', 'textUnderlineOffset', 'fontSmoothing', 'placeholderColor',
        'placeholderOpacity', 'caretColor', 'accentColor', 'opacity', 'backgroundBlendMode', 'mixBlendMode',
        'boxShadow', 'boxShadowColor', 'outlineStyle', 'outlineWidth', 'outlineOffset', 'outlineColor', 'ringWidth',
        'ringColor', 'ringOpacity', 'ringOffsetWidth', 'ringOffsetColor', 'blur', 'brightness', 'contrast',
        'dropShadow', 'grayscale', 'hueRotate', 'invert', 'saturate', 'sepia', 'filter', 'backdropBlur',
        'backdropBrightness', 'backdropContrast', 'backdropGrayscale', 'backdropHueRotate', 'backdropInvert',
        'backdropOpacity', 'backdropSaturate', 'backdropSepia', 'backdropFilter', 'transitionProperty',
        'transitionDelay', 'transitionDuration', 'transitionTimingFunction', 'willChange', 'contain', 'content',
        'forcedColorAdjust',
    ];

    private const FUTURE = ['hoverOnlyWhenSupported', 'respectDefaultRingColorOpacity', 'disableColorOpacityUtilitiesByDefault', 'relativeContentPathsByDefault'];
    private const EXPERIMENTAL = ['optimizeUniversalDefaults', 'generalizedModifiers'];
    private const FLAG_DEFAULTS = ['generalizedModifiers' => true];

    /** @var array<string,callable> content extractors by extension (`DEFAULT` = every extension) */
    public array $contentExtract = [];
    /** @var array<string,callable> content transformers by extension */
    public array $contentTransform = [];
    public bool $contentRelative = false;

    /** Port of normalizeConfig(): `content`/`purge` shapes, glob validation and the deprecation warning. */
    private function normalizeContent($content, $purge): void
    {
        $validFile = static fn($f): bool => is_string($f) || (is_array($f) && isset($f['raw']) && is_string($f['raw']) && (empty($f['extension']) || is_string($f['extension'])));
        $isList = static fn($v): bool => is_array($v) && array_is_list($v);
        $valid = false;
        if (empty($purge) && !empty($content) && is_array($content)) {
            if ($isList($content)) {
                $valid = count(array_filter($content, $validFile)) === count($content);
            } else {
                $valid = array_diff(array_keys($content), ['files', 'relative', 'extract', 'transform']) === []
                    && $isList($content['files'] ?? null)
                    && count(array_filter($content['files'], $validFile)) === count($content['files'])
                    && (!isset($content['relative']) || is_bool($content['relative']));
                foreach (['extract', 'transform'] as $k) {
                    if (isset($content[$k]) && !self::isFunction($content[$k])) {
                        foreach ((array)$content[$k] as $fn) {
                            $valid = $valid && self::isFunction($fn);
                        }
                    }
                }
            }
        }
        if (!$valid) {
            $this->warn('purge-deprecation', [
                'The `purge`/`content` options have changed in Tailwind CSS v3.0.',
                'Update your configuration file to eliminate this warning.',
                'https://tailwindcss.com/docs/upgrade-guide#configure-content-sources',
            ]);
        }
        $files = [];
        if ($isList($purge)) {
            $files = $purge;
        } elseif (is_array($purge) && $isList($purge['content'] ?? null)) {
            $files = $purge['content'];
        } elseif ($isList($content)) {
            $files = $content;
        } elseif (is_array($content) && $isList($content['content'] ?? null)) {
            $files = $content['content'];
        } elseif (is_array($content) && $isList($content['files'] ?? null)) {
            $files = $content['files'];
        }
        $this->content = $files;
        if (is_array($content) && !empty($content['relative'])) {
            $this->contentRelative = (bool)$content['relative'];
        } else {
            $this->contentRelative = $this->flag('relativeContentPathsByDefault');
        }
        foreach (['extract' => 'contentExtract', 'transform' => 'contentTransform'] as $k => $prop) {
            $v = is_array($content) ? ($content[$k] ?? null) : null;
            if (self::isFunction($v)) {
                $this->{$prop}['DEFAULT'] = $v;
            } elseif (is_array($v)) {
                foreach ($v as $ext => $fn) {
                    if (self::isFunction($fn)) {
                        $this->{$prop}[(string)$ext] = $fn;
                    }
                }
            }
        }
        foreach ($files as $f) {
            if (is_string($f) && preg_match('/{([^,]*?)}/', $f)) {
                $this->warn('invalid-glob-braces', [
                    "The glob pattern $f in your Tailwind CSS configuration is invalid.",
                    'Update it to ' . preg_replace('/{([^,]*?)}/', '$1', $f) . ' to silence this warning.',
                ]);
                break;
            }
        }
        if ($files === []) {
            $this->warn('content-problems', [
                'The `content` option in your Tailwind CSS configuration is missing or empty.',
                'Configure your content sources or your generated CSS will be missing styles.',
                'https://tailwindcss.com/docs/content-configuration',
            ]);
        }
    }

    /**
     * SECURITY (CWE-94): only real function values (closures, invokable objects) count as extractors/transformers.
     * `is_callable()` would also accept strings such as `"system"` or `["Class","method"]` from a JSON config (data-only
     * `--safe` mode included) and run them on the content files, which are untrusted.
     *
     * @param mixed $v
     */
    private static function isFunction($v): bool
    {
        return $v instanceof Closure || (is_object($v) && method_exists($v, '__invoke'));
    }

    private function normalizeLists(): void
    {
        if ($this->blocklist !== [] && count(array_filter($this->blocklist, 'is_string')) !== count($this->blocklist)) {
            $this->warn('blocklist-invalid', [
                'The `blocklist` option must be an array of strings.',
                'https://tailwindcss.com/docs/content-configuration#discarding-classes',
            ]);
            $this->blocklist = [];
        }
    }

    /** @var list<array{id:string,messages:list<string>}> warnings collected while resolving/compiling (like Tailwind's log.warn) */
    public array $warnings = [];

    /** @param list<string> $messages */
    public function warn(string $id, array $messages): void
    {
        foreach ($this->warnings as $w) {
            if ($w['id'] === $id) {
                return;
            }
        }
        $this->warnings[] = ['id' => $id, 'messages' => $messages];
    }

    /** Port of Tailwind's `flagEnabled()`. */
    public function flag(string $name): bool
    {
        if (in_array($name, self::FUTURE, true)) {
            $set = $this->future;
        } elseif (in_array($name, self::EXPERIMENTAL, true)) {
            $set = $this->experimental;
        } else {
            return false;
        }
        if ($set === 'all') {
            return true;
        }
        return (bool)(is_array($set) && array_key_exists($name, $set) ? $set[$name] : (self::FLAG_DEFAULTS[$name] ?? false));
    }

    private function __construct(string $cwd)
    {
        $this->cwd = $cwd;
    }

    /** @param array<string,mixed> $user */
    public static function resolve(array $user = [], ?string $cwd = null, ?string $path = null): self
    {
        $self = new self($cwd ?? (getcwd() ?: '.'));
        $self->path = $path;
        $self->limits = Limits::from((array)($user['limits'] ?? []));
        $self->future = $user['future'] ?? [];
        $self->experimental = $user['experimental'] ?? [];
        return $self->build(self::allConfigs($user, $self), $user);
    }

    /**
     * Like Tailwind's resolveConfig([c1, c2, …]) (first = highest priority), without the implicit default preset.
     *
     * @param list<array<string,mixed>> $configs
     */
    public static function resolveObjects(array $configs, ?string $cwd = null): self
    {
        $self = new self($cwd ?? (getcwd() ?: '.'));
        $self->limits = Limits::from([]);
        $self->future = $configs[0]['future'] ?? [];
        $self->experimental = $configs[0]['experimental'] ?? [];
        return $self->build($configs, $configs[0] ?? []);
    }

    /**
     * Port of getAllConfigs(): the config, the configs of enabled feature flags, then the presets (each of which
     * inherits the default preset unless it has a `presets` key), highest priority first.
     *
     * @param array<string,mixed> $config
     * @return list<array<string,mixed>>
     */
    private static function allConfigs(array $config, self $flags): array
    {
        $default = ['theme' => DefaultTheme::get(), 'presets' => []];
        $configs = [];
        foreach (array_reverse($config['presets'] ?? [$default]) as $preset) {
            if ($preset instanceof Closure) {
                $preset = $preset();
            }
            foreach (self::allConfigs($preset, $flags) as $c) {
                $configs[] = $c;
            }
        }
        $features = [];
        if ($flags->flagOf($config, 'respectDefaultRingColorOpacity')) {
            $features[] = ['theme' => ['ringColor' => static fn(Closure $theme) => ['DEFAULT' => '#3b82f67f'] + (array)$theme('colors')]];
        }
        if ($flags->flagOf($config, 'disableColorOpacityUtilitiesByDefault')) {
            $features[] = ['corePlugins' => ['backgroundOpacity' => false, 'borderOpacity' => false, 'divideOpacity' => false, 'placeholderOpacity' => false, 'ringOpacity' => false, 'textOpacity' => false]];
        }
        return array_merge([$config], $features, $configs);
    }

    /** `flag()` for an arbitrary config array (presets can carry their own flags). */
    private function flagOf(array $config, string $name): bool
    {
        $future = $this->future;
        $experimental = $this->experimental;
        $this->future = $config['future'] ?? [];
        $this->experimental = $config['experimental'] ?? [];
        $r = $this->flag($name);
        $this->future = $future;
        $this->experimental = $experimental;
        return $r;
    }

    /**
     * Port of extractPluginConfigs(): every config followed by the configs its plugins contribute (recursively).
     *
     * @param list<array<string,mixed>> $configs
     * @return list<array<string,mixed>>
     */
    private static function extractPluginConfigs(array $configs): array
    {
        $all = [];
        foreach ($configs as $config) {
            $all[] = $config;
            foreach ($config['plugins'] ?? [] as $plugin) {
                $cfg = self::normalizePlugin($plugin)['config'];
                if ($cfg !== []) {
                    foreach (self::extractPluginConfigs([$cfg]) as $c) {
                        $all[] = $c;
                    }
                }
            }
        }
        return $all;
    }

    /**
     * @param list<array<string,mixed>> $configs highest priority first
     * @param array<string,mixed> $user
     */
    private function build(array $configs, array $user): self
    {
        $all = self::extractPluginConfigs($configs);
        $all[] = ['prefix' => '', 'important' => false, 'separator' => ':'];

        // plugins: the plugin lists of the configs themselves, lowest priority first
        $plugins = [];
        foreach (array_reverse($configs) as $c) {
            foreach ($c['plugins'] ?? [] as $p) {
                $plugins[] = self::normalizePlugin($p);
            }
        }
        $this->plugins = $plugins;

        // theme: top-level keys from the first config that defines them; `extend` entries are collected
        $base = [];
        $extends = [];
        foreach ($all as $c) {
            foreach ($c['theme'] ?? [] as $k => $v) {
                if ($k === 'extend') {
                    foreach ((array)$v as $ek => $ev) {
                        $extends[$ek] = array_merge([$ev], $extends[$ek] ?? []); // lowest priority first, highest last
                    }
                    continue;
                }
                if (!array_key_exists($k, $base)) {
                    $base[$k] = $v;
                }
            }
        }
        $this->theme = new Theme($base, $extends);

        // core plugins: configurePlugins() from the lowest priority config up
        $list = self::CORE_PLUGINS;
        foreach (array_reverse($all) as $c) {
            if (!array_key_exists('corePlugins', $c)) {
                continue;
            }
            $cp = $c['corePlugins'];
            $list = $cp instanceof Closure ? array_values($cp(['corePlugins' => $list])) : self::configurePluginsList($cp, $list);
        }
        $this->corePlugins = $list;
        $this->corePluginSet = array_fill_keys($list, true);

        // every other key: the first config that defines it wins
        $merged = [];
        foreach ($all as $c) {
            foreach ($c as $k => $v) {
                if ($k !== 'theme' && $k !== 'plugins' && $k !== 'presets' && !array_key_exists($k, $merged)) {
                    $merged[$k] = $v;
                }
            }
        }
        $this->raw = $merged;
        $this->raw['theme'] = $this->theme;
        $this->autoprefixer = isset($merged['autoprefixer']) ? (bool) $merged['autoprefixer'] : null;
        $this->nesting = isset($merged['nesting']) ? (bool) $merged['nesting'] : null;
        foreach (['safelist', 'blocklist'] as $s) {
            $v = $merged[$s] ?? [];
            $this->{$s} = is_array($v) ? array_values($v) : [];
        }

        $this->normalizeContent($merged['content'] ?? null, $merged['purge'] ?? null);
        $prefix = $merged['prefix'] ?? '';
        if ($prefix instanceof Closure) {
            $this->warn('prefix-function', [
                'As of Tailwind CSS v3.0, `prefix` cannot be a function.',
                'Update `prefix` in your configuration to be a string to eliminate this warning.',
                'https://tailwindcss.com/docs/upgrade-guide#prefix-cannot-be-a-function',
            ]);
            $prefix = '';
        }
        $this->prefix = (string)$prefix;
        if ($this->safelist === []) {
            // legacy locations: content.safelist, purge.safelist, purge.options.safelist
            $content = $merged['content'] ?? null;
            $purge = $merged['purge'] ?? null;
            foreach ([is_array($content) ? ($content['safelist'] ?? null) : null, is_array($purge) ? ($purge['safelist'] ?? null) : null, is_array($purge) ? ($purge['options']['safelist'] ?? null) : null] as $cand) {
                if (is_array($cand) && ($cand === [] || array_is_list($cand))) {
                    $this->safelist = $cand;
                    break;
                }
            }
        }
        $this->normalizeLists();
        $this->important = $merged['important'] ?? false;
        $this->separator = (string)($merged['separator'] ?? ':');
        $this->darkMode = $merged['darkMode'] ?? 'media';
        if ($this->separator === '-') {
            throw new InvalidArgumentException("The '-' character cannot be used as a custom separator in JIT mode due to parsing ambiguity. Please use another character like '_' instead.");
        }
        if ($this->separator === '') {
            throw new InvalidArgumentException('The `separator` option cannot be empty.');
        }
        return $this;
    }

    /** Config file names looked up by discover(), in order. */
    public const FILE_NAMES = ['tailwind.config.php', 'tailwind.config.json', 'tailwind.config.js', 'tailwind.config.cjs', 'tailwind.config.mjs'];

    /** The first config file in a directory (like Tailwind, which looks for tailwind.config.js), or null. */
    public static function discover(string $dir): ?string
    {
        foreach (self::FILE_NAMES as $name) {
            if (is_file($dir . '/' . $name)) {
                return $dir . '/' . $name;
            }
        }
        return null;
    }

    /** @var \Hyva\TwPhp\V3\Bridge\JsBridge|null keeps the Node process of a JavaScript config alive */
    public $bridge = null;

    /**
     * @param bool $allowCode false = data-only mode: only `.json` configs are accepted and no PHP is executed
     * @param \Hyva\TwPhp\V3\Bridge\BridgeLimits|null $bridgeLimits limits of the Node process of a JavaScript config
     *        (time, message size, depth); null: the defaults
     * @param string $node the Node binary that runs a JavaScript config: a program name looked up on PATH, or a path;
     *        started without a shell; `node` by default
     */
    public static function load(string $path, ?string $cwd = null, bool $allowCode = true, ?\Hyva\TwPhp\V3\Bridge\BridgeLimits $bridgeLimits = null, string $node = 'node'): self
    {
        $abs = realpath($path);
        if ($abs === false) {
            throw new InvalidArgumentException("Config file not found: $path");
        }
        if (preg_match('/\.(c|m)?js$/', $abs)) {
            if (!$allowCode) {
                throw new InvalidArgumentException("Refusing to execute a JavaScript config in data-only mode: $path");
            }
            [$bridge, $ready] = \Hyva\TwPhp\V3\Bridge\JsBridge::spawn($abs, $node, $bridgeLimits);
            $cfg = self::resolve(\Hyva\TwPhp\V3\Bridge\JsPlugins::toConfig($ready['resolved'], $ready['ops'], $bridge), $cwd ?? dirname($abs), $abs);
            $cfg->bridge = $bridge;
            return $cfg;
        }
        if (substr_compare($abs, '.json', -strlen('.json')) === 0) {
            $raw = json_decode((string)file_get_contents($abs), true);
        } else {
            if (!$allowCode) {
                throw new InvalidArgumentException("Refusing to execute PHP config in data-only mode: $path");
            }
            $raw = (static fn() => require $abs)();
        }
        if (!is_array($raw)) {
            throw new InvalidArgumentException("Config file must return an array: $path");
        }
        if (isset($raw['twphp'], $raw['ops'], $raw['config'])) {
            // exported from a JavaScript config (`tw-php config:export`): data only, no Node needed
            $raw = \Hyva\TwPhp\V3\Bridge\JsPlugins::toConfig((array)$raw['config'], (array)$raw['ops'], \Hyva\TwPhp\V3\Bridge\JsBridge::none());
        }
        return self::resolve($raw, $cwd, $abs);
    }

    /** @return array{handler:Closure,config:array}
     * @param mixed $p */
    private static function normalizePlugin($p): array
    {
        if ($p instanceof Closure) {
            return ['handler' => $p, 'config' => []];
        }
        if ($p instanceof PluginInterface) {
            return ['handler' => static fn(PluginApi $api) => $p->register($api), 'config' => $p->config()];
        }
        if (is_array($p) && ($p['handler'] ?? null) instanceof Closure) {
            return ['handler' => $p['handler'], 'config' => $p['config'] ?? []];
        }
        throw new InvalidArgumentException('Invalid plugin: expected a Closure, PluginInterface or [handler, config] array.');
    }

    /**
     * Port of Tailwind's configurePlugins() on a plain list of plugin names.
     *
     * @param mixed $pluginConfig false, a list (replaces), a map name => false|true, or null (no change)
     * @param list<string> $plugins
     * @return list<string>
     */
    public static function configurePluginsList($pluginConfig, array $plugins): array
    {
        // PHP cannot tell `[]` from `{}`: an empty array leaves the list alone (use `false` to disable everything)
        if ($pluginConfig === null || $pluginConfig === []) {
            return $plugins;
        }
        if (is_array($pluginConfig) && array_is_list($pluginConfig)) {
            return array_values(array_map('strval', $pluginConfig));
        }
        $names = [];
        foreach ($plugins as $p) {
            if ($pluginConfig !== false && ($pluginConfig[$p] ?? null) !== false) {
                $names[$p] = true;
            }
        }
        if (is_array($pluginConfig)) {
            foreach ($pluginConfig as $k => $v) {
                if ($v !== false) {
                    $names[(string)$k] = true;
                }
            }
        }
        return array_map('strval', array_keys($names));
    }

    public function coreEnabled(string $name): bool
    {
        return isset($this->corePluginSet[$name]);
    }

    /**
     * A copy of this configuration with one core plugin switched off, like `corePlugins: { <name>: false }` in a Tailwind
     * config (e.g. `withoutCorePlugin('preflight')` for CSS that is added to a page that already has a reset). Call it before the
     * configuration is handed to a {@see \Hyva\TwPhp\Compiler}; the original instance is not changed and the fingerprint (so every
     * cache key) of the copy differs. A plugin that is already off is a no-op.
     *
     * @throws InvalidArgumentException when `$name` is not the name of a Tailwind 3 core plugin
     */
    public function withoutCorePlugin(string $name): self
    {
        if (!in_array($name, self::CORE_PLUGINS, true)) {
            throw new InvalidArgumentException('Unknown core plugin "' . substr($name, 0, 64) . '".');
        }
        $copy = clone $this;
        if (!isset($copy->corePluginSet[$name])) {
            return $copy;
        }
        unset($copy->corePluginSet[$name]);
        $copy->corePlugins = array_values(array_diff($copy->corePlugins, [$name]));
        $copy->disabledCorePlugins[] = $name;
        sort($copy->disabledCorePlugins);
        return $copy;
    }

    /** Stable fingerprint when the config came from a file, else null. */
    public function fingerprint(): ?string
    {
        if ($this->path === null) {
            return null;
        }
        if ($this->disabledCorePlugins !== []) {
            return md5($this->path . '|' . filemtime($this->path) . '|' . filesize($this->path) . '|' . $this->cwd . '|-' . implode(',', $this->disabledCorePlugins));
        }
        return md5($this->path . '|' . filemtime($this->path) . '|' . filesize($this->path) . '|' . $this->cwd);
    }
}
