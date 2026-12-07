<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Rpc;

/** Stands for an explicit JavaScript `undefined` property value (`{ DEFAULT: undefined }`), distinct from `null`. */
final class Undefined
{
    /** @var self|null */
    private static $instance;

    public static function get(): self
    {
        return self::$instance ?? (self::$instance = new self());
    }
}
