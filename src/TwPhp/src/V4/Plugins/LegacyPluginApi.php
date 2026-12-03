<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Plugins;

use Hyva\TwPhp\Plugin\PluginApi as V3PluginApi;
use Hyva\TwPhp\V4\Compat\PluginApi;
use Hyva\TwPhp\V4\Utils\Escape;
use Hyva\TwPhp\V4\Utils\Segment;

/**
 * The Tailwind CSS 3 plugin API ({@see V3PluginApi}, the one `Hyva\TwPhp\Plugin\PluginInterface::register()` receives)
 * implemented on top of the Tailwind 4 plugin API, so that the native PHP ports of the official plugins
 * (`Hyva\TwPhp\TailwindPlugins\Forms`, `Typography`, ...) can run in a v4 stylesheet. The calls are forwarded one to one; the few v3-only
 * extras (`e()`, `corePlugins()`, the `sortFn` option of `matchVariant`) are translated.
 */
final class LegacyPluginApi extends V3PluginApi
{
    /** @var PluginApi */
    private $v4;

    public function __construct(PluginApi $v4)
    {
        // deliberately not calling the parent constructor: the v3 registry/theme/config are not used
        $this->v4 = $v4;
    }

    public function addDefaults(string $group, array $declarations): void
    {
        // v3 internal (shared `--tw-*` defaults); v4 declares them with @property
    }

    public function addBase(array $css): void
    {
        $this->v4->addBase($css);
    }

    public function addUtilities(array $css, array $options = []): void
    {
        $this->v4->addUtilities($css, $options === [] ? null : $options);
    }

    public function addComponents(array $css, array $options = []): void
    {
        $this->v4->addComponents($css, $options === [] ? null : $options);
    }

    public function matchUtilities(array $utilities, array $options = []): void
    {
        $this->v4->matchUtilities($utilities, $options === [] ? null : $options);
    }

    public function matchComponents(array $components, array $options = []): void
    {
        $this->v4->matchComponents($components, $options === [] ? null : $options);
    }

    public function addVariant(string $name, $definition, array $options = [], array $mutates = [], ?\Closure $mutator = null): void
    {
        if ($definition instanceof \Closure) {
            $definition = $definition();
        }
        if (is_string($definition) && $definition !== '' && $definition[0] !== '@') {
            // a v3 selector list string (`& h1, & h2`) is a list of parallel selectors in the v4 API (separate rules)
            $parts = Segment::segment($definition, ',');
            if (count($parts) > 1) {
                $definition = array_map('trim', $parts);
            }
        }
        $this->v4->addVariant($name, $definition);
    }

    public function matchVariant(string $name, callable $fn, array $options = []): void
    {
        if (isset($options['sortFn']) && !isset($options['sort'])) {
            $options['sort'] = $options['sortFn'];
        }
        unset($options['sortFn']);
        $this->v4->matchVariant($name, $fn, $options === [] ? null : $options);
    }

    public function theme(string $path, $default = null)
    {
        return $this->v4->theme($path, $default);
    }

    public function config(string $path, $default = null)
    {
        return $this->v4->config($path, $default);
    }

    public function corePlugins(string $name): bool
    {
        return true;
    }

    public function e(string $className): string
    {
        return Escape::escape($className);
    }

    public function prefix(string $className): string
    {
        return $this->v4->prefix($className);
    }
}
