<?php

declare(strict_types=1);

namespace Hyva\TwPhp\Plugin;

use Hyva\TwPhp\V3\Config;
use Hyva\TwPhp\V3\Css\CssInJs;
use Hyva\TwPhp\V3\Engine\Registry;
use Hyva\TwPhp\V3\Theme\Theme;
use Hyva\TwPhp\Util\Str;

/**
 * The object handed to plugins; mirrors Tailwind's plugin API.
 *
 * CSS is given as nested PHP arrays (the equivalent of CSS-in-JS objects):
 *
 *   $api->addComponents(['.btn' => ['padding' => '.5rem 1rem', '&:hover' => ['opacity' => '.9']]]);
 *   $api->matchUtilities(['tab' => fn($v) => ['tab-size' => $v]], ['values' => $api->theme('tabSize')]);
 */
class PluginApi
{
    private Registry $reg;
    private Theme $theme;
    private Config $config;
    public function __construct(Registry $reg, Theme $theme, Config $config)
    {
        $this->reg = $reg;
        $this->theme = $theme;
        $this->config = $config;
    }

    /** @param array<string,string> $declarations */
    public function addDefaults(string $group, array $declarations): void
    {
        $this->reg->defaults[$group] = ($this->reg->defaults[$group] ?? []) + $declarations;
    }

    public function addBase(array $css): void
    {
        // Like Tailwind: base rules are looked up by class (unused class rules are dropped), never prefixed.
        $this->reg->registerStaticNodes(CssInJs::toNodes($css), Registry::BASE, null, true, false, false);
    }

    public function addUtilities(array $css, array $options = []): void
    {
        $this->reg->registerStatic($css, Registry::UTILITIES, $options['defaults'] ?? null, (bool)($options['respectPrefix'] ?? true), (bool)($options['respectImportant'] ?? true), $this->config->prefix);
    }

    public function addComponents(array $css, array $options = []): void
    {
        $this->reg->registerStatic($css, Registry::COMPONENTS, $options['defaults'] ?? null, (bool)($options['respectPrefix'] ?? true), (bool)($options['respectImportant'] ?? false), $this->config->prefix);
    }

    /**
     * @param array<string,callable> $utilities prefix => fn(mixed $value, array $ctx): ?array
     * @param array{values?:array,type?:string|list<string>,supportsNegativeValues?:bool,modifiers?:string|array|null,filterDefault?:bool} $options
     */
    public function matchUtilities(array $utilities, array $options = []): void
    {
        $this->match($utilities, $options, Registry::UTILITIES);
    }

    public function matchComponents(array $components, array $options = []): void
    {
        $this->match($components, $options, Registry::COMPONENTS);
    }

    private function match(array $fns, array $o, int $layer): void
    {
        $types = [];
        foreach ((array)($o['type'] ?? 'any') as $t) {
            if (is_array($t)) { // ['position', ['preferOnConflict' => true]]
                $types[] = ['type' => (string)$t[0], 'prefer' => !empty(($t[1] ?? [])['preferOnConflict'])];
            } else {
                $t = (string)$t;
                $types[] = ['type' => rtrim($t, '!'), 'prefer' => substr_compare($t, '!', -strlen('!')) === 0];
            }
        }
        $values = $o['values'] ?? [];
        if (!empty($o['filterDefault'])) {
            unset($values['DEFAULT']);
        }
        // One sort offset per call, like Tailwind: candidates of different prefixes in the same call
        // are ordered alphabetically by class name.
        $order = $this->reg->order++;
        foreach ($fns as $prefix => $fn) {
            $this->reg->matches[(string)$prefix][] = [
                'fn' => $fn,
                'values' => $values,
                'types' => $types,
                'negative' => (bool)($o['supportsNegativeValues'] ?? false),
                'modifiers' => $o['modifiers'] ?? null,
                'filterDefault' => (bool)($o['filterDefault'] ?? false),
                'layer' => $layer,
                'order' => $order,
                'group' => $o['defaults'] ?? null,
                'respectPrefix' => (bool)($o['respectPrefix'] ?? true),
                'respectImportant' => (bool)($o['respectImportant'] ?? $layer === Registry::UTILITIES),
            ];
        }
    }

    /**
     * @param string|list<string>|\Closure():(string|list<string>) $definition
     *   Format strings: '&:hover', '@media (min-width: 1px)', '@media print { &:hover }'
     */
    public function addVariant(string $name, $definition, array $options = [], array $mutates = [], ?\Closure $mutator = null): void
    {
        if ($definition instanceof \Closure) {
            $definition = $definition();
        }
        $prefix = $this->config->prefix;
        $pfx = static fn($f) => is_array($f) ? array_map(static fn($x) => \Hyva\TwPhp\Util\SelectorPrefix::apply((string)$x, $prefix), $f) : \Hyva\TwPhp\Util\SelectorPrefix::apply((string)$f, $prefix);
        $order = isset($options['before']) ? $this->reg->orderBefore($options['before']) : null;
        $this->reg->addVariant($name, array_map($pfx, (array)$definition), false, $order, $mutates, $mutator);
    }

    /**
     * @param callable(string,array):(string|list<string>|null) $fn
     * @param array{values?:array,sort?:callable} $options
     */
    public function matchVariant(string $name, callable $fn, array $options = []): void
    {
        $this->reg->matchVariants[$name] = [
            'name' => $name,
            'order' => (float)$this->reg->nextVariantOrder(),
            'fn' => $fn,
            'values' => $options['values'] ?? [],
            'sort' => $options['sort'] ?? null,
            'sortFn' => $options['sortFn'] ?? null,
            'plugin' => true,
        ];
    }

    /**
     * @param mixed $default
     * @return mixed
     */
    public function theme(string $path, $default = null)
    {
        return $this->theme->get($path, $default);
    }

    /**
     * @param mixed $default
     * @return mixed
     */
    public function config(string $path, $default = null)
    {
        $cur = $this->config->raw;
        foreach (explode('.', $path) as $seg) {
            if (!is_array($cur) || !array_key_exists($seg, $cur)) {
                return $default;
            }
            $cur = $cur[$seg];
        }
        return $cur;
    }

    public function corePlugins(string $name): bool
    {
        return $this->config->coreEnabled($name);
    }

    /** Escape a class name for use in a selector. */
    public function e(string $className): string
    {
        return Str::escapeClass($className);
    }

    /** Apply the configured prefix to a class name. */
    public function prefix(string $className): string
    {
        return $this->config->prefix . $className;
    }
}
