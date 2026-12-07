<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Rpc;

use Hyva\TwPhp\V4\CompileResult;
use Hyva\TwPhp\V4\Engine;

/** JSON adapter for `index.ts` (`compile`, `build`, `__unstable__loadDesignSystem`). */
final class Index
{
    /** @var array<int,CompileResult> */
    private static $results = [];
    /** @var array<int,\Hyva\TwPhp\V4\DesignSystem> */
    private static $designSystems = [];
    /** @var int */
    private static $next = 1;

    /**
     * @param array<string,mixed> $opts JSON options: base, from, polyfills, hasLoadStylesheet, hasLoadModule
     * @return array<string,mixed>
     */
    public static function compile(string $css, array $opts = []): array
    {
        // console.warn of JavaScript receives the warnings of the engine (tests spy on it)
        \Hyva\TwPhp\V4\CssUtility::$warn = static function (string $message): void {
            Host::call('warn', [$message]);
        };
        $result = Engine::compile($css, self::options($opts));
        $id = self::$next++;
        self::$results[$id] = $result;
        // a test process compiles hundreds of stylesheets: keep only the most recent ones
        unset(self::$results[$id - 60]);
        return [
            'id' => $id,
            'sources' => $result->sources(),
            'root' => $result->root(),
            'features' => $result->features(),
        ];
    }

    /**
     * The decoded source map of the last build; `originalPosition.source` is an index into `sources`
     * (the shim turns it back into the shared object).
     *
     * @return array<string,mixed>
     */
    public static function buildSourceMap(int $id): array
    {
        return self::$results[$id]->buildSourceMap();
    }

    /** @param list<string> $candidates */
    public static function build(int $id, array $candidates): string
    {
        return self::$results[$id]->build(array_map('strval', $candidates));
    }

    /** The optimised (flattened) CSS for the candidates: what `optimize()` of the CLI is compared against. */
    public static function buildOptimized(int $id, array $candidates): string
    {
        $result = self::$results[$id];
        $result->build(array_map('strval', $candidates));
        return \Hyva\TwPhp\V4\AstUtil::toCss(\Hyva\TwPhp\V4\Port\Optimizer::optimize($result->ast()));
    }

    /**
     * @param array<string,mixed> $opts
     */
    public static function loadDesignSystem(string $css, array $opts = []): int
    {
        $ds = Engine::loadDesignSystem($css, self::options($opts));
        $id = self::$next++;
        self::$designSystems[$id] = $ds;
        return $id;
    }

    public static function designSystem(int $id): \Hyva\TwPhp\V4\DesignSystem
    {
        return self::$designSystems[$id];
    }

    /**
     * @param array<string,mixed> $opts
     * @return array<string,mixed>
     */
    private static function options(array $opts): array
    {
        $o = [];
        foreach (['base', 'from', 'polyfills'] as $k) {
            if (isset($opts[$k])) {
                $o[$k] = $opts[$k];
            }
        }
        if (!empty($opts['hasLoadStylesheet'])) {
            $o['loadStylesheet'] = static function (string $id, string $base): array {
                return Host::call('loadStylesheet', [$id, $base]);
            };
        }
        if (!empty($opts['hasLoadModule'])) {
            $o['loadModule'] = static function (string $id, string $base, string $hint): array {
                $r = Host::call('loadModule', [$id, $base, $hint]);
                // the JavaScript module (plugin function, config object...) arrives as handles + data
                $r['module'] = Marshal::fromJs($r['module'] ?? null);
                return $r;
            };
        }
        return $o;
    }
}
