<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Rpc;

use SplObjectStorage;
use Hyva\TwPhp\V4\Compat\CallableWithProps;
use Hyva\TwPhp\V4\Compat\PluginApi;
use Hyva\TwPhp\V4\Compat\PluginUtils;

/**
 * Value marshalling between PHP and the JavaScript test harness for things JSON cannot carry: functions.
 *
 * Functions travel as handles:
 *  - PHP -> JS:  `{"$fn": id}` (a PHP callable; JS calls it with `Handles::call(id, args)`), optionally with `"props"`
 *                (a function that also has properties, see {@see CallableWithProps} / {@see PluginUtils}) or
 *                `{"$js": id}` (a JavaScript function that earlier came to PHP and now goes back).
 *  - JS -> PHP:  `{"$fn": id}` (a JavaScript function; PHP calls it through the `invoke` callback), optionally with
 *                `"props"`, or `{"$php": id}` (a PHP callable that earlier went to JS and now comes back).
 * Objects with a `toArray()` method (candidates, utility values...) go to JS as arrays; a {@see PluginApi} goes as an
 * object of its methods.
 */
final class Marshal
{
    /** @var array<int,callable> */
    private static $handles = [];
    /** @var SplObjectStorage|null object => handle id */
    private static $handleIds;
    /** @var int */
    private static $nextHandle = 1;
    /** @var SplObjectStorage|null proxy Closure => JS function id */
    private static $jsIds;

    /**
     * PHP value -> JSON-able value.
     *
     * @param mixed $v
     * @param array<int,true> $inProgress ids of function objects being encoded (cycles)
     * @return mixed
     */
    public static function toJs($v, array &$inProgress = [])
    {
        if (is_array($v)) {
            if ($v === []) {
                // an empty PHP array is an empty JavaScript object in the compat data model (see Compat\Js)
                return new \stdClass();
            }
            $out = [];
            foreach ($v as $k => $item) {
                $out[$k] = self::toJs($item, $inProgress);
            }
            return $out;
        }
        if (!is_object($v)) {
            return $v;
        }
        if ($v instanceof Undefined) {
            return ['$u' => 1];
        }
        if (self::$jsIds !== null && isset(self::$jsIds[$v])) {
            return ['$js' => self::$jsIds[$v]];
        }
        if ($v instanceof PluginApi) {
            return self::toJs($v->toClosures(), $inProgress);
        }
        if ($v instanceof PluginUtils) {
            $id = self::handleId($v);
            if (isset($inProgress[$id])) {
                return ['$fn' => $id];
            }
            $inProgress[$id] = true;
            $props = ['theme' => ['$fn' => $id], 'colors' => self::toJs($v->colors, $inProgress)];
            unset($inProgress[$id]);
            return ['$fn' => $id, 'props' => $props];
        }
        if ($v instanceof CallableWithProps) {
            $id = self::handleId($v);
            if (isset($inProgress[$id])) {
                return ['$fn' => $id];
            }
            $inProgress[$id] = true;
            $props = self::toJs($v->props, $inProgress);
            unset($inProgress[$id]);
            return $props === [] ? ['$fn' => $id] : ['$fn' => $id, 'props' => $props];
        }
        if (method_exists($v, 'toArray')) {
            return self::toJs($v->toArray(), $inProgress);
        }
        if (is_callable($v)) {
            return ['$fn' => self::handleId($v)];
        }
        return null;
    }

    /**
     * JSON-decoded value from JS -> PHP value (function handles become Closures).
     *
     * @param mixed $v
     * @return mixed
     */
    public static function fromJs($v)
    {
        if (!is_array($v)) {
            return $v;
        }
        if (isset($v['$u']) && count($v) === 1) {
            return Undefined::get();
        }
        if (isset($v['$fn']) && is_int($v['$fn']) && count($v) <= 2) {
            return self::proxy($v['$fn'], isset($v['props']) && is_array($v['props']) ? self::fromJs($v['props']) : null);
        }
        if (isset($v['$php']) && is_int($v['$php']) && count($v) === 1) {
            return self::$handles[$v['$php']] ?? null;
        }
        $out = [];
        foreach ($v as $k => $item) {
            $out[$k] = self::fromJs($item);
        }
        return $out;
    }

    /**
     * The `Handles::call` entry: runs PHP callable `$id` with arguments from JS.
     *
     * @param list<mixed> $args
     * @return mixed
     */
    public static function invoke(int $id, array $args)
    {
        if (!isset(self::$handles[$id])) {
            throw new \Exception('Unknown PHP function handle ' . $id);
        }
        $fn = self::$handles[$id];
        return self::toJs($fn(...array_map([self::class, 'fromJs'], $args)));
    }

    /** @param array<string,mixed>|null $props */
    private static function proxy(int $id, ?array $props)
    {
        $fn = static function (...$args) use ($id) {
            return self::fromJs(Host::call('invoke', [$id, array_map(static function ($a) {
                return self::toJs($a);
            }, $args)]));
        };
        if (self::$jsIds === null) {
            self::$jsIds = new SplObjectStorage();
        }
        self::$jsIds[$fn] = $id;
        if ($props === null || $props === []) {
            return $fn;
        }
        $withProps = new CallableWithProps($fn, $props);
        self::$jsIds[$withProps] = $id;
        return $withProps;
    }

    /** @param object $o */
    private static function handleId($o): int
    {
        if (self::$handleIds === null) {
            self::$handleIds = new SplObjectStorage();
        }
        if (isset(self::$handleIds[$o])) {
            return self::$handleIds[$o];
        }
        $id = self::$nextHandle++;
        self::$handles[$id] = $o;
        self::$handleIds[$o] = $id;
        return $id;
    }
}
