<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Compat;

/**
 * A JavaScript function that also carries properties (`Object.assign(fn, { theme: fn, colors })`, or a plugin's
 * `__isOptionsFunction` flag). Invoke it like the function; read the properties from {@see self::$props}.
 */
final class CallableWithProps
{
    /** @var callable */
    public $fn;
    /** @var array<string,mixed> */
    public $props;

    /** @param array<string,mixed> $props */
    public function __construct(callable $fn, array $props = [])
    {
        $this->fn = $fn;
        $this->props = $props;
    }

    /** @return mixed */
    public function __invoke(...$args)
    {
        return ($this->fn)(...$args);
    }
}
