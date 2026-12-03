<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Rpc;

/**
 * The channel to JavaScript for PHP code running inside the test-harness server (see tests/tw4-harness).
 *
 * The protocol is line based JSON in both directions and re-entrant:
 *  - JS -> PHP request  {"mod","fn","args"}          answered by PHP with {"result":…} or {"error":…,"name":…}
 *  - PHP -> JS callback {"cb","id","args"}           answered by JS with {"cbResult":id,"result":…} or {"cbResult":id,"error":…}
 * While PHP waits for a callback result ({@see Host::call()}) JavaScript may send new requests (e.g. a plugin function
 * calling `api.addUtilities`); PHP serves them (they may call back again) before the awaited result arrives. Requests
 * and callbacks therefore nest like a call stack.
 */
final class Host
{
    /** @var resource|null */
    private static $in;
    /** @var resource|null */
    private static $out;
    /** @var int */
    private static $id = 0;

    /**
     * @param resource $in
     * @param resource $out
     */
    public static function init($in, $out): void
    {
        self::$in = $in;
        self::$out = $out;
    }

    public static function available(): bool
    {
        return self::$out !== null;
    }

    /**
     * Serves one JS -> PHP request and returns the JSON response line (without the newline).
     *
     * @param array<string,mixed> $req
     */
    public static function dispatch(array $req): string
    {
        try {
            // Test-harness entry point (tests/tw4-harness), never reachable from a build. Still: only plain class and method
            // names, and only public static methods of the engine's own namespaces (CWE-470).
            $mod = $req['mod'] ?? null;
            $fn = $req['fn'] ?? null;
            if (!is_string($mod) || !is_string($fn) || preg_match('/^[A-Z][A-Za-z0-9]*(?:\\\\[A-Z][A-Za-z0-9]*)*$/', $mod) !== 1
                || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $fn) !== 1 || (isset($req['args']) && !is_array($req['args']))) {
                throw new \InvalidArgumentException('Invalid request.');
            }
            $class = 'Hyva\\TwPhp\\V4\\Rpc\\' . $mod;
            if (!class_exists($class)) {
                $class = 'Hyva\\TwPhp\\V4\\' . $mod;
            }
            $method = class_exists($class) && method_exists($class, $fn) ? new \ReflectionMethod($class, $fn) : null;
            if ($method === null || !$method->isPublic() || !$method->isStatic()) {
                throw new \InvalidArgumentException('Unknown operation ' . $mod . '::' . $fn);
            }
            $result = $class::{$fn}(...array_values($req['args'] ?? []));
            $json = json_encode(['result' => $result], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE);
            if ($json === false) {
                $json = json_encode(['error' => 'cannot encode result: ' . json_last_error_msg()]);
            }
        } catch (\Throwable $e) {
            $json = json_encode(['error' => $e->getMessage(), 'name' => (new \ReflectionClass($e))->getShortName()], JSON_INVALID_UTF8_SUBSTITUTE);
        }
        return (string) $json;
    }

    /**
     * Calls the JavaScript callback `$name` and waits for its result (serving nested requests meanwhile).
     *
     * @param list<mixed> $args
     * @return mixed
     */
    public static function call(string $name, array $args = [])
    {
        if (self::$out === null) {
            throw new \RuntimeException("No JavaScript host to call `$name`.");
        }
        $id = ++self::$id;
        fwrite(self::$out, json_encode(['cb' => $name, 'id' => $id, 'args' => $args], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
        fflush(self::$out);
        while (($line = fgets(self::$in)) !== false) {
            $msg = json_decode($line, true);
            if (!is_array($msg)) {
                continue;
            }
            if (($msg['cbResult'] ?? null) === $id) {
                if (isset($msg['error'])) {
                    throw new \Exception((string) $msg['error']);
                }
                return $msg['result'] ?? null;
            }
            if (isset($msg['mod'])) {
                fwrite(self::$out, self::dispatch($msg) . "\n");
                fflush(self::$out);
            }
        }
        throw new \RuntimeException('JavaScript host went away.');
    }

    /** `console.warn(message)` in the test harness; a log line elsewhere. */
    public static function warn(string $message): void
    {
        if (self::available()) {
            self::call('warn', [$message]);
        } else {
            error_log($message);
        }
    }
}
