<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Bridge;

/**
 * A function value from a JavaScript config (e.g. a colour defined as `({ opacityValue }) => …`). It travels through
 * the engine as a string token and is called back into Node where the value is finally used.
 */
final class JsFn
{
    private const PREFIX = "\0jsfn:";

    public static ?JsBridge $bridge = null;
    public int $id;

    public function __construct(int $id)
    {
        $this->id = $id;
    }

    public function __toString(): string
    {
        return self::PREFIX . $this->id;
    }

    public static function isToken(string $s): bool
    {
        return $s !== '' && $s[0] === "\0" && strncmp($s, self::PREFIX, strlen(self::PREFIX)) === 0;
    }

    /**
     * @param array<string,mixed> $arg
     */
    public static function call(string $token, array $arg): string
    {
        if (self::$bridge === null) {
            return '';
        }
        $r = self::$bridge->call((int)substr($token, strlen(self::PREFIX)), [$arg === [] ? new \stdClass() : $arg]);
        return is_scalar($r) ? (string)$r : '';
    }

    /**
     * Replaces `{"__fn": id}` markers in decoded JSON by JsFn values.
     *
     * @param mixed $v
     * @return mixed
     */
    public static function revive($v)
    {
        if (!is_array($v)) {
            return $v;
        }
        if (count($v) === 1 && isset($v['__fn']) && is_int($v['__fn'])) {
            return new self($v['__fn']);
        }
        foreach ($v as $k => $item) {
            $v[$k] = self::revive($item);
        }
        return $v;
    }
}
