<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Compat;

/**
 * The argument of a theme value callback (`({ theme, colors }) => …`; `PluginUtils` of resolve-config.ts). In JS this
 * is the `theme()` function itself with `theme` and `colors` properties; in PHP it is invokable, has a `theme()`
 * method and a `colors` property, and also supports `$utils['theme']` / `$utils['colors']`:
 *
 *   static function ($u) { return Js::merge($u->theme('spacing'), ['x' => '1px']); }
 */
final class PluginUtils implements \ArrayAccess
{
    /** @var callable (string $path, mixed $defaultValue = null): mixed */
    private $themeFn;
    /** @var array<string,mixed> */
    public $colors;

    /** @param callable $themeFn */
    public function __construct($themeFn, array $colors)
    {
        $this->themeFn = $themeFn;
        $this->colors = $colors;
    }

    /** @param mixed $defaultValue @return mixed */
    public function theme(string $path, $defaultValue = null)
    {
        return ($this->themeFn)($path, $defaultValue);
    }

    /** @param mixed $defaultValue @return mixed */
    public function __invoke(string $path, $defaultValue = null)
    {
        return ($this->themeFn)($path, $defaultValue);
    }

    public function offsetExists($offset): bool
    {
        return $offset === 'theme' || $offset === 'colors';
    }

    #[\ReturnTypeWillChange]
    public function offsetGet($offset)
    {
        if ($offset === 'theme') {
            return $this->themeFn;
        }
        return $offset === 'colors' ? $this->colors : null;
    }

    #[\ReturnTypeWillChange]
    public function offsetSet($offset, $value): void
    {
        throw new \LogicException('PluginUtils is read-only');
    }

    #[\ReturnTypeWillChange]
    public function offsetUnset($offset): void
    {
        throw new \LogicException('PluginUtils is read-only');
    }
}
