<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Engine;

use Hyva\TwPhp\Css\AtRule;
use Hyva\TwPhp\V3\Css\CssInJs;
use Hyva\TwPhp\Css\Node;
use Hyva\TwPhp\Css\Rule;
use Hyva\TwPhp\Util\Str;

/** Everything plugins register: utilities, components, base styles and variants. */
final class Registry
{
    public const BASE = 0;
    public const COMPONENTS = 1;
    public const UTILITIES = 2;
    /** Rules that use any variant live here and are emitted after all plain utilities (like Tailwind). */
    public const VARIANTS = 3;
    public const ARBITRARY_ORDER = 1_000_000_000;

    /** @var array<string,list<array{nodes:list<Node>,layer:int,order:int,group:?string}>> */
    public array $statics = [];
    /** @var array<string,list<array<string,mixed>>> */
    public array $matches = [];
    /**
     * Rules that are always included (selectors without classes: @keyframes, element rules, …).
     *
     * @var list<array{nodes:list<Node>,layer:int,order:int,group:?string}>
     */
    public array $universal = [];
    /** @var array<string,array<string,string>> */
    public array $defaults = [];
    /** @var array<string,Variant> */
    public array $variants = [];
    /** @var array<string,array{order:float,fn:callable,values:array,sort:?callable}> */
    public array $matchVariants = [];
    /** @var array<string,float> */
    public array $orders = [];
    public int $order = 0;
    private int $nodeSeq = 0;
    public int $variantCounter = 0;

    public function nextVariantOrder(): int
    {
        return ++$this->variantCounter;
    }

    /**
     * @param list<string|list<string>> $formats a plain string is one variant function; a nested list holds the
     *        parallel alternatives returned by a single function
     */
    public function addVariant(string $name, array $formats, bool $content = false, ?float $order = null, array $mutates = [], ?\Closure $mutator = null): void
    {
        $parsed = [];
        foreach (array_values($formats) as $fn => $f) {
            $mut = isset($mutates[$fn]) ? ['mut' => (int)$mutates[$fn]] : [];
            if (is_array($f)) {
                foreach (array_values($f) as $pi => $alt) {
                    $parsed[] = Variant::parseFormat((string)$alt) + ['fn' => $fn, 'pi' => $pi] + $mut;
                }
            } else {
                $parsed[] = Variant::parseFormat((string)$f) + ['fn' => $fn, 'pi' => 0] + $mut;
            }
        }
        $v = new Variant($order ?? (float)$this->nextVariantOrder(), $parsed, $content);
        $v->mutator = $mutator;
        $this->variants[$name] = $v;
    }

    /**
     * Port of insertInto(variantList, name, {before}): position the new variant right before the first of the targets
     * (or before the last registered variant when none of them exists yet).
     *
     * @param string|list<string> $before
     */
    public function orderBefore($before): float
    {
        $orders = [];
        foreach ((array)$before as $t) {
            if (isset($this->variants[$t])) {
                $orders[] = $this->variants[$t]->order;
            } elseif (isset($this->matchVariants[$t])) {
                $orders[] = $this->matchVariants[$t]['order'];
            }
        }
        if ($orders === []) {
            $all = [];
            foreach ($this->variants as $v) {
                $all[] = $v->order;
            }
            foreach ($this->matchVariants as $m) {
                $all[] = $m['order'];
            }
            $orders = $all === [] ? [1.0] : [max($all)];
        }
        // a hair below the target (and below variants already inserted there)
        $target = min($orders);
        $taken = $this->beforeSlots[(string)$target] ?? 0;
        $this->beforeSlots[(string)$target] = $taken + 1;
        return $target - 0.002 * ($taken + 1) - 0.0001;
    }

    /** @var array<string,int> */
    private array $beforeSlots = [];

    /**
     * Like Tailwind, every top-level key (or list element) gets its own sort offset,
     * so utilities come out in definition order.
     *
     * @param array<mixed> $css
     */
    public function registerStatic(array $css, int $layer, ?string $group = null, bool $respectPrefix = true, bool $respectImportant = true, string $prefix = ''): void
    {
        if (array_is_list($css)) {
            foreach ($css as $item) {
                if (is_array($item)) {
                    $this->registerStatic($item, $layer, $group, $respectPrefix, $respectImportant, $prefix);
                }
            }
            return;
        }
        foreach ($css as $key => $value) {
            $this->registerStaticNodes(CssInJs::toNodes([$key => $value]), $layer, $group, false, $respectPrefix, $respectImportant, $prefix);
        }
    }

    /**
     * @param list<Node> $nodes
     * @param bool $each give every top-level node its own sort offset (user `@layer` blocks)
     */
    public function registerStaticNodes(array $nodes, int $layer, ?string $group = null, bool $each = false, bool $respectPrefix = true, bool $respectImportant = true, string $prefix = ''): void
    {
        if ($each) {
            foreach ($nodes as $node) {
                $this->registerStaticNodes([$node], $layer, $group, false, $respectPrefix, $respectImportant, $prefix);
            }
            return;
        }
        // Like Tailwind's withIdentifiers(): every (rule, class name) pair gets its own sort offset, in rule order
        // (the universal "always emit" entry of a rule comes first).
        foreach ($nodes as $node) {
            $names = self::classesOf($node, $always);
            $nid = $this->nodeSeq++; // stable id of the registered rule (it is found through each of its classes)
            // With a prefix, Tailwind prefixes every class of the registered rule; the lookup name stays unprefixed.
            $pfx = $respectPrefix && $prefix !== '';
            if ($pfx) {
                self::prefixClasses($node, $prefix);
            }
            if ($always) {
                $this->universal[] = ['nodes' => [$node], 'layer' => $layer, 'order' => $this->order++, 'group' => $group, 'respectPrefix' => $respectPrefix, 'respectImportant' => $respectImportant];
            }
            foreach ($names as $name) {
                $this->statics[(string)$name][] = ['nodes' => [$node], 'layer' => $layer, 'order' => $this->order++, 'group' => $group, 'respectPrefix' => $respectPrefix, 'respectImportant' => $respectImportant, 'prefixed' => $pfx, 'nid' => $nid];
            }
        }
    }

    /** Prefixes every class in the selectors of a node (port of prefixSelector). */
    private static function prefixClasses(Node $n, string $prefix): void
    {
        if ($n instanceof Rule) {
            try {
                $list = \Hyva\TwPhp\V3\Css\Selector::parse($n->selector);
            } catch (\InvalidArgumentException $e) {
                return;
            }
            \Hyva\TwPhp\V3\Css\Selector::walkClasses($list, static function (\Hyva\TwPhp\V3\Css\SelNode $c) use ($prefix): void {
                $c->value = $prefix . $c->value;
                $c->raw = '.' . Str::escapeClass($c->value);
            });
            $n->selector = \Hyva\TwPhp\V3\Css\Selector::stringify($list);
        } elseif ($n instanceof AtRule && $n->nodes !== null && strpos($n->name, 'keyframes') === false) {
            foreach ($n->nodes as $c) {
                self::prefixClasses($c, $prefix);
            }
        }
    }

    /**
     * Class names a node can be requested by (classes inside :not() are ignored, like Tailwind).
     *
     * @param bool $always set to true when the node must always be emitted (some selector has no class)
     * @return list<string>
     */
    public static function classesOf(Node $n, ?bool &$always = null): array
    {
        $sels = [];
        self::collectSelectors($n, $sels);
        $names = [];
        $always = $sels === [];
        foreach ($sels as $sel) {
            foreach (Str::splitTop($sel, ',') as $part) {
                $part = (string)preg_replace('/:not(\((?:[^()]++|(?1))*\))/', '', $part);
                if (preg_match_all('/\.((?:\\\\.|[\w-])+)/', $part, $m)) {
                    foreach ($m[1] as $raw) {
                        $names[preg_replace('/\\\\(.)/s', '$1', $raw)] = true;
                    }
                } else {
                    $always = true;
                }
            }
        }
        if ($names === []) {
            $always = true;
        }
        return array_map('strval', array_keys($names));
    }

    /** @param list<string> $out */
    private static function collectSelectors(Node $n, array &$out): void
    {
        if ($n instanceof Rule) {
            $out[] = $n->selector;
        } elseif ($n instanceof AtRule && $n->nodes !== null && strpos($n->name, 'keyframes') === false) {
            foreach ($n->nodes as $c) {
                self::collectSelectors($c, $out);
            }
        }
    }
}
