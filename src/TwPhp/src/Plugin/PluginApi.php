<?php

declare(strict_types=1);

namespace Hyva\TwPhp\Plugin;

/**
 * The object handed to plugins; mirrors Tailwind's plugin API.
 *
 * CSS is given as nested PHP arrays (the equivalent of CSS-in-JS objects):
 *
 *   $api->addComponents(['.btn' => ['padding' => '.5rem 1rem', '&:hover' => ['opacity' => '.9']]]);
 *   $api->matchUtilities(['tab' => fn($v) => ['tab-size' => $v]], ['values' => $api->theme('tabSize')]);
 *
 * Bundled v4-only subset: the Tailwind CSS 3 engine that implemented this API is not included. The only
 * implementation is {@see \Hyva\TwPhp\V4\Plugins\LegacyPluginApi}, which runs these plugins in a Tailwind CSS 4 build.
 */
abstract class PluginApi
{
    /** @param array<string,string> $declarations */
    abstract public function addDefaults(string $group, array $declarations): void;

    abstract public function addBase(array $css): void;

    abstract public function addUtilities(array $css, array $options = []): void;

    abstract public function addComponents(array $css, array $options = []): void;

    /**
     * @param array<string,callable> $utilities prefix => fn(mixed $value, array $ctx): ?array
     * @param array{values?:array,type?:string|list<string>,supportsNegativeValues?:bool,modifiers?:string|array|null,filterDefault?:bool} $options
     */
    abstract public function matchUtilities(array $utilities, array $options = []): void;

    abstract public function matchComponents(array $components, array $options = []): void;

    /**
     * @param string|list<string>|\Closure():(string|list<string>) $definition
     *   Format strings: '&:hover', '@media (min-width: 1px)', '@media print { &:hover }'
     */
    abstract public function addVariant(string $name, $definition, array $options = [], array $mutates = [], ?\Closure $mutator = null): void;

    /**
     * @param callable(string,array):(string|list<string>|null) $fn
     * @param array{values?:array,sort?:callable} $options
     */
    abstract public function matchVariant(string $name, callable $fn, array $options = []): void;

    /**
     * @param mixed $default
     * @return mixed
     */
    abstract public function theme(string $path, $default = null);

    /**
     * @param mixed $default
     * @return mixed
     */
    abstract public function config(string $path, $default = null);

    abstract public function corePlugins(string $name): bool;

    /** Escape a class name for use in a selector. */
    abstract public function e(string $className): string;

    /** Apply the configured prefix to a class name. */
    abstract public function prefix(string $className): string;
}
