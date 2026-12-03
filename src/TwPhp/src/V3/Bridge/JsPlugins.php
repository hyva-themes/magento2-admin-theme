<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Bridge;

use Closure;
use Hyva\TwPhp\V3\Config;
use Hyva\TwPhp\Css\AtRule;
use Hyva\TwPhp\Css\Node;
use Hyva\TwPhp\Css\Parser;
use Hyva\TwPhp\Css\Printer;
use Hyva\TwPhp\Css\Rule;
use Hyva\TwPhp\Plugin\PluginApi;

/**
 * Turns the operations recorded by the Node side (src/node-bridges/v3/prepare.cjs) into PHP plugin API calls; the callbacks of
 * matchUtilities/matchVariant call back into Node.
 */
final class JsPlugins
{
    /**
     * @param array<string,mixed> $resolved the resolved config (as JSON) produced by the Node side
     * @param list<array<string,mixed>> $ops
     * @return array<string,mixed> a config array for Config::resolve()
     */
    public static function toConfig(array $resolved, array $ops, JsBridge $bridge): array
    {
        JsFn::$bridge = $bridge;
        $resolved['theme'] = JsFn::revive($resolved['theme'] ?? []);
        $content = $resolved['content'] ?? [];
        $files = (array)($content['files'] ?? []);
        $fn = static function ($ref) use ($bridge): ?Closure {
            if (!is_array($ref) || !isset($ref['__fn'])) {
                return null;
            }
            $id = (int)$ref['__fn'];
            return static fn(string $s) => $bridge->call($id, [$s]);
        };
        $extract = [];
        $transform = [];
        foreach ((array)($content['extract'] ?? []) as $ext => $ref) {
            if (($f = $fn($ref)) !== null) {
                $extract[$ext] = $f;
            }
        }
        foreach ((array)($content['transform'] ?? []) as $ext => $ref) {
            if (($f = $fn($ref)) !== null) {
                $transform[$ext] = $f;
            }
        }
        $config = [
            'presets' => [],
            'theme' => (array)($resolved['theme'] ?? []),
            'content' => ['files' => $files, 'relative' => (bool)($content['relative'] ?? false)]
                + ($extract !== [] ? ['extract' => $extract] : [])
                + ($transform !== [] ? ['transform' => $transform] : []),
            'plugins' => [['handler' => static fn(PluginApi $api) => self::replay($api, $ops, $bridge), 'config' => []]],
        ];
        foreach (['prefix', 'important', 'separator', 'darkMode', 'corePlugins', 'safelist', 'blocklist', 'future', 'experimental'] as $k) {
            if (array_key_exists($k, $resolved)) {
                $config[$k] = $resolved[$k];
            }
        }
        return $config;
    }

    /** Pairwise variant sort function in Node, with the results cached (it is called O(n log n) times). */
    private static function memoizedSort(JsBridge $bridge, int $id): Closure
    {
        $cache = [];
        return static function (array $a, array $b) use ($bridge, $id, &$cache): int {
            $key = json_encode([$a, $b]);
            return $cache[$key] ??= (int)$bridge->call($id, [$a, $b]);
        };
    }

    /** Applies a rule-mutating variant function (in Node) to PHP nodes: CSS goes over, mutated CSS comes back. */
    private static function mutator(JsBridge $bridge): Closure
    {
        return static function (int $id, array $nodes) use ($bridge): array {
            $originalSelectors = [];
            $probe = array_map(static fn(Node $n) => clone $n, $nodes);
            $walk = static function (array $list) use (&$walk, &$originalSelectors): void {
                foreach ($list as $n) {
                    if ($n instanceof Rule) {
                        $originalSelectors[] = $n->selector;
                        $n->selector = '.__twphp_candidate__';
                    }
                    if (($n instanceof Rule || $n instanceof AtRule) && $n->nodes !== null) {
                        $walk($n->nodes);
                    }
                }
            };
            $walk($probe);
            $css = Printer::print($probe);
            $out = (string)$bridge->call($id, [$css]);
            $parsed = Parser::parse($out);
            $i = 0;
            $restore = static function (array $list) use (&$restore, &$i, $originalSelectors): void {
                foreach ($list as $n) {
                    if ($n instanceof Rule) {
                        $n->selector = $originalSelectors[$i] ?? ($originalSelectors[count($originalSelectors) - 1] ?? $n->selector);
                        $i++;
                    }
                    if (($n instanceof Rule || $n instanceof AtRule) && $n->nodes !== null) {
                        $restore($n->nodes);
                    }
                }
            };
            $restore($parsed);
            return $parsed;
        };
    }

    /** @param list<array<string,mixed>> $ops */
    public static function replay(PluginApi $api, array $ops, JsBridge $bridge): void
    {
        foreach ($ops as $op) {
            switch ($op['op']) {
                case 'base':
                    $api->addBase((array)$op['css']);
                    break;
                case 'defaults':
                    $api->addDefaults((string)$op['group'], (array)$op['declarations']);
                    break;
                case 'components':
                    $api->addComponents((array)$op['css'], (array)($op['options'] ?? []));
                    break;
                case 'utilities':
                    $api->addUtilities((array)$op['css'], (array)($op['options'] ?? []));
                    break;
                case 'matchUtilities':
                case 'matchComponents':
                    $fns = [];
                    foreach ((array)$op['fns'] as $prefix => $id) {
                        $id = (int)$id;
                        $fns[(string)$prefix] = static function ($value, array $ctx = []) use ($bridge, $id) {
                            $r = $bridge->call($id, [$value, ['modifier' => $ctx['modifier'] ?? null]]);
                            return $r;
                        };
                    }
                    $options = (array)($op['options'] ?? []);
                    if ($op['op'] === 'matchUtilities') {
                        $api->matchUtilities($fns, $options);
                    } else {
                        $api->matchComponents($fns, $options);
                    }
                    break;
                case 'variant':
                    $api->addVariant((string)$op['name'], (array)$op['formats'], (array)($op['options'] ?? []), (array)($op['mutates'] ?? []), self::mutator($bridge));
                    break;
                case 'matchVariant':
                    $id = (int)$op['fn'];
                    $options = (array)($op['options'] ?? []);
                    $sortId = $op['sort'] ?? null;
                    $api->matchVariant(
                        (string)$op['name'],
                        static fn($value, array $ctx = []) => $bridge->call($id, [$value, ['modifier' => $ctx['modifier'] ?? null]]),
                        $options + ($sortId !== null ? ['sortFn' => self::memoizedSort($bridge, (int)$sortId)] : []),
                    );
                    break;
            }
        }
    }
}
