<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Bridge;

use SplObjectStorage;
use Hyva\TwPhp\V4\Compat\CallableWithProps;
use Hyva\TwPhp\V4\Compat\PluginApi;
use Hyva\TwPhp\V4\Compat\PluginUtils;
use Hyva\TwPhp\V4\Rpc\Undefined;

/**
 * Value marshalling between PHP and the Node bridge for what JSON cannot carry: functions.
 *
 *  - PHP -> JS: a PHP callable is `{"$fn": id}` (JavaScript calls it with the `call` operation), with `"props"` when it is
 *    a function that also has properties ({@see CallableWithProps}, {@see PluginUtils}); a JavaScript function that
 *    earlier came to PHP and now goes back is `{"$js": id}`; {@see Undefined} is `{"$u": 1}`. A {@see PluginApi} goes as an
 *    object of its methods. An empty PHP array is an empty JavaScript object (the compat data model, see Compat\Js).
 *  - JS -> PHP: a JavaScript function is `{"$fn": id[, "props": {...}]}` (PHP calls it through the `call` operation);
 *    a PHP callable that went to JavaScript and comes back is `{"$php": id}`.
 *
 * Only callables that PHP itself handed out can be called from JavaScript (by handle number); JavaScript cannot name an
 * arbitrary PHP function. Everything decoded from Node is data or a proxy closure: nothing is ever evaluated.
 * One instance per bridge process (handles are meaningless in another process).
 */
final class Wire
{
    public const MAX_DEPTH = 256;
    public const MAX_HANDLES = 200000;
    /** @var int maximum number of values decoded for one message */
    public const MAX_NODES = 5000000;

    /** @var callable(string,array):mixed sends a request to Node and returns the result */
    private $request;
    /** @var array<int,callable> */
    private $handles = [];
    /** @var SplObjectStorage|null object => handle id */
    private $handleIds;
    /** @var int */
    private $nextHandle = 1;
    /** @var SplObjectStorage|null proxy closure => JS function id */
    private $jsIds;
    /** @var array<int,callable> JS function id => proxy (so that one JS function is one PHP object) */
    private $proxies = [];
    /** @var int */
    private $nodes = 0;

    /** @param callable(string,array):mixed $request */
    public function __construct(callable $request)
    {
        $this->request = $request;
        $this->handleIds = new SplObjectStorage();
        $this->jsIds = new SplObjectStorage();
    }

    /**
     * PHP value -> JSON-able value.
     *
     * @param mixed $v
     * @param array<int,true> $inProgress ids of function objects being encoded (cycles)
     * @return mixed
     */
    public function toJs($v, array &$inProgress = [], int $depth = 0)
    {
        if ($depth > self::MAX_DEPTH) {
            throw new NodeBridgeException('A value passed to JavaScript is nested too deeply.');
        }
        if (is_array($v)) {
            if ($v === []) {
                return new \stdClass();
            }
            $out = [];
            foreach ($v as $k => $item) {
                $out[$k] = $this->toJs($item, $inProgress, $depth + 1);
            }
            return $out;
        }
        if (!is_object($v)) {
            return is_float($v) && !is_finite($v) ? null : $v;
        }
        if ($v instanceof Undefined) {
            return ['$u' => 1];
        }
        if (isset($this->jsIds[$v])) {
            return ['$js' => $this->jsIds[$v]];
        }
        if ($v instanceof PluginApi) {
            return $this->toJs($v->toClosures(), $inProgress, $depth + 1);
        }
        if ($v instanceof PluginUtils) {
            $id = $this->handleId($v);
            if (isset($inProgress[$id])) {
                return ['$fn' => $id];
            }
            $inProgress[$id] = true;
            $props = ['theme' => ['$fn' => $id], 'colors' => $this->toJs($v->colors, $inProgress, $depth + 1)];
            unset($inProgress[$id]);
            return ['$fn' => $id, 'props' => $props];
        }
        if ($v instanceof CallableWithProps) {
            $id = $this->handleId($v);
            if (isset($inProgress[$id])) {
                return ['$fn' => $id];
            }
            $inProgress[$id] = true;
            $props = $this->toJs($v->props, $inProgress, $depth + 1);
            unset($inProgress[$id]);
            return $props instanceof \stdClass ? ['$fn' => $id] : ['$fn' => $id, 'props' => $props];
        }
        if (method_exists($v, 'toArray')) {
            return $this->toJs($v->toArray(), $inProgress, $depth + 1);
        }
        if (is_callable($v)) {
            return ['$fn' => $this->handleId($v)];
        }
        return null;
    }

    /**
     * JSON-decoded value from JS -> PHP value (function handles become Closures).
     *
     * @param mixed $v
     * @return mixed
     */
    public function fromJs($v, int $depth = 0)
    {
        if (!is_array($v)) {
            return $v;
        }
        if ($depth > self::MAX_DEPTH) {
            throw new NodeBridgeException('A value received from JavaScript is nested too deeply.');
        }
        if (++$this->nodes > self::MAX_NODES) {
            throw new NodeBridgeException('A message from JavaScript contains too many values.');
        }
        if (isset($v['$u']) && count($v) === 1) {
            return Undefined::get();
        }
        if (isset($v['$fn']) && is_int($v['$fn']) && count($v) <= 2) {
            return $this->proxy($v['$fn'], isset($v['props']) && is_array($v['props']) ? $this->fromJs($v['props'], $depth + 1) : null);
        }
        if (isset($v['$php']) && is_int($v['$php']) && count($v) === 1) {
            return $this->handles[$v['$php']] ?? null;
        }
        $out = [];
        foreach ($v as $k => $item) {
            $out[$k] = $this->fromJs($item, $depth + 1);
        }
        return $out;
    }

    /** Resets the per-message value budget (call before decoding each message). */
    public function beginMessage(): void
    {
        $this->nodes = 0;
    }

    /**
     * The `call` operation from JavaScript: runs the PHP callable `$id` that was handed out earlier.
     *
     * @param list<mixed> $args
     * @return mixed
     */
    public function invoke(int $id, array $args)
    {
        if (!isset($this->handles[$id])) {
            throw new \Exception('Unknown PHP function handle ' . $id);
        }
        $fn = $this->handles[$id];
        $this->beginMessage();
        $decoded = [];
        foreach ($args as $a) {
            $decoded[] = $this->fromJs($a);
        }
        return $this->toJs($fn(...$decoded));
    }

    /** @param array<string,mixed>|null $props */
    private function proxy(int $id, ?array $props)
    {
        if (isset($this->proxies[$id])) {
            $fn = $this->proxies[$id];
        } else {
            $request = $this->request;
            $fn = function (...$args) use ($id, $request) {
                $encoded = [];
                foreach ($args as $a) {
                    $encoded[] = $this->toJs($a);
                }
                return $this->fromJs($request('call', [$id, $encoded]));
            };
            $this->jsIds[$fn] = $id;
            $this->proxies[$id] = $fn;
        }
        if ($props === null || $props === []) {
            return $fn;
        }
        $withProps = new CallableWithProps($fn, $props);
        $this->jsIds[$withProps] = $id;
        return $withProps;
    }

    /** @param object $o */
    private function handleId($o): int
    {
        if (isset($this->handleIds[$o])) {
            return $this->handleIds[$o];
        }
        if ($this->nextHandle > self::MAX_HANDLES) {
            throw new NodeBridgeException('Too many functions were passed to JavaScript.');
        }
        $id = $this->nextHandle++;
        $this->handles[$id] = $o;
        $this->handleIds[$o] = $id;
        return $id;
    }
}
