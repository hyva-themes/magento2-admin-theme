<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Theme;

use Closure;
use Hyva\TwPhp\Util\Str;

/**
 * Resolved theme. Top-level values may be Closures `fn(Closure $theme, array $helpers)`,
 * and `theme.extend` entries are deep-merged on top, exactly like Tailwind's resolveConfig.
 */
final class Theme
{
    /**
     * @var array<string, mixed>
     */
    private array $base;
    /**
     * @var array<string, list<mixed>>
     */
    private array $extends = [];
    private const MISSING = "\0__missing__";

    /** @var array<string,mixed> */
    private array $resolved = [];
    /** @var array<string,bool> */
    private array $resolving = [];
    /** @var array<string,mixed> value of a key while its `extend` entries are still being merged */
    private array $partial = [];
    private ?Closure $getter = null;

    /**
     * @param array<string,mixed> $base
     * @param array<string,list<mixed>> $extends
     */
    public function __construct(array $base, array $extends = [])
    {
        $this->base = $base;
        $this->extends = $extends;
    }

    public function has(string $path): bool
    {
        return $this->lookup($path) !== self::MISSING;
    }

    /**
     * @param mixed $default
     * @return mixed
     */
    public function get(string $path, $default = null)
    {
        $v = $this->lookup($path);
        return $v === self::MISSING ? $default : $v;
    }

    /** Returns the internal "missing" sentinel when the path doesn't exist.
     * @return mixed */
    public function lookup(string $path)
    {
        $segs = self::parsePath($path);
        if ($segs === []) {
            return self::MISSING;
        }
        $key = $segs[0][0];
        // Allow dotted top-level keys? Top-level keys never contain dots.
        $root = $this->resolveKey($key);
        if ($root === self::MISSING) {
            return self::MISSING;
        }
        return $this->walk($root, $segs, 1);
    }

    /**
     * Like lookup() but with explicit path segments (each one a plain key, dots allowed), like dlv() with an array path.
     *
     * @param list<string> $segments
     * @return mixed
     */
    public function lookupSegments(array $segments)
    {
        if ($segments === []) {
            return self::MISSING;
        }
        $root = $this->resolveKey($segments[0]);
        if ($root === self::MISSING) {
            return self::MISSING;
        }
        return $this->walk($root, array_map(static fn($s) => [(string)$s, true], $segments), 1);
    }

    /**
     * Every top-level key, fully resolved (closures evaluated, `extend` merged).
     *
     * @return array<string,mixed>
     */
    public function all(): array
    {
        $out = [];
        foreach ($this->topLevelKeys() as $k) {
            $out[$k] = $this->resolveKey($k);
        }
        return $out;
    }

    /** @return list<string> */
    public function topLevelKeys(): array
    {
        return array_map('strval', array_values(array_unique(array_merge(array_keys($this->base), array_keys($this->extends)))));
    }

    /**
     * @param mixed $v
     */
    public static function isMissing($v): bool
    {
        return $v === self::MISSING;
    }

    /** @return list<array{0:string,1:bool}> */
    public static function parsePath(string $p): array
    {
        $segs = [];
        $buf = '';
        $n = strlen($p);
        for ($i = 0; $i < $n; $i++) {
            $c = $p[$i];
            if ($c === '[') {
                if ($buf !== '') {
                    $segs[] = [$buf, false];
                    $buf = '';
                }
                $j = strpos($p, ']', $i);
                if ($j === false) {
                    $j = $n;
                }
                $segs[] = [(string) substr($p, $i + 1, $j - $i - 1), true];
                $i = $j;
                continue;
            }
            if ($c === '.') {
                if ($buf !== '') {
                    $segs[] = [$buf, false];
                    $buf = '';
                }
                continue;
            }
            $buf .= $c;
        }
        if ($buf !== '') {
            $segs[] = [$buf, false];
        }
        return $segs;
    }

    /**
     * @param mixed $node
     * @return mixed
     */
    private function walk($node, array $segs, int $i)
    {
        if ($node instanceof Closure) {
            $node = $node($this->getter(), $this->helpers());
        }
        $n = count($segs);
        if ($i === $n) {
            return $node;
        }
        if (!is_array($node)) {
            return self::MISSING;
        }
        $key = '';
        for ($j = $i; $j < $n; $j++) {
            if ($j > $i && $segs[$j][1]) {
                break;
            }
            $key = $j === $i ? $segs[$j][0] : $key . '.' . $segs[$j][0];
            if (array_key_exists($key, $node)) {
                $r = $this->walk($node[$key], $segs, $j + 1);
                if ($r !== self::MISSING) {
                    return $r;
                }
            }
            if ($segs[$j][1]) {
                break;
            }
        }
        return self::MISSING;
    }

    /**
     * @return mixed
     */
    private function resolveKey(string $key)
    {
        if (array_key_exists($key, $this->resolved)) {
            return $this->resolved[$key];
        }
        if (!array_key_exists($key, $this->base) && !isset($this->extends[$key])) {
            return $this->resolved[$key] = self::MISSING;
        }
        if (isset($this->resolving[$key])) {
            // Re-entrant lookup (e.g. an `extend.colors` closure calling theme('colors.x')):
            // answer with the value built so far, like Tailwind's resolveConfig.
            return $this->partial[$key] ?? [];
        }
        $this->resolving[$key] = true;
        $value = $this->base[$key] ?? [];
        if ($value instanceof Closure) {
            $value = $value($this->getter(), $this->helpers());
        }
        $this->partial[$key] = $value;
        foreach ($this->extends[$key] ?? [] as $ext) {
            if ($ext instanceof Closure) {
                $ext = $ext($this->getter(), $this->helpers());
            }
            $value = self::mergeExtend($value, $ext);
            $this->partial[$key] = $value;
        }
        unset($this->resolving[$key], $this->partial[$key]);
        return $this->resolved[$key] = $value;
    }

    private function getter(): Closure
    {
        return $this->getter ??= fn(string $path, $default = null) => $this->get($path, $default);
    }

    /** @return array<string,Closure> */
    public function helpers(): array
    {
        return [
            'theme' => $this->getter(),
            'colors' => DefaultTheme::colors(),
            'negative' => static function (array $scale): array {
                $out = [];
                foreach ($scale as $k => $v) {
                    if ($v === '0' || !is_scalar($v)) {
                        continue;
                    }
                    $neg = Str::negate((string)$v);
                    if ($neg !== null) {
                        $out['-' . $k] = $neg;
                    }
                }
                return $out;
            },
            'breakpoints' => static function (array $screens): array {
                $out = [];
                foreach ($screens as $k => $v) {
                    if (is_string($v)) {
                        $out['screen-' . $k] = $v;
                    }
                }
                return $out;
            },
        ];
    }

    private static function isObject($v): bool
    {
        return is_array($v) && ($v === [] || !array_is_list($v));
    }

    private static function isListOfObjects($v): bool
    {
        return is_array($v) && $v !== [] && array_is_list($v) && self::isObject($v[0]);
    }

    /**
     * Port of resolveConfig's mergeWith({}, base, extension, mergeExtensionCustomizer): objects merge deeply, arrays of
     * objects concatenate, other arrays are replaced.
     *
     * @param mixed $a
     * @param mixed $b
     * @return mixed
     */
    public static function mergeExtend($a, $b)
    {
        // PHP lists of scalars with sequential keys (`[0 => 0, 1 => '.25rem']`) are numeric-keyed objects when they are
        // extended by an object
        if (self::isObject($b) && $b !== [] && is_array($a) && $a !== [] && array_is_list($a) && !self::isListOfObjects($a)) {
            return self::mergeExtendObjects($a, $b);
        }
        if (!self::isObject($b) || !self::isObject($a)) {
            return self::customize($a, $b, true);
        }
        return self::mergeExtendObjects($a, $b);
    }

    private static function mergeExtendObjects(array $a, array $b): array
    {
        foreach ($b as $k => $v) {
            $a[$k] = self::customize(array_key_exists($k, $a) ? $a[$k] : null, $v, array_key_exists($k, $a));
        }
        return $a;
    }

    /**
     * @param mixed $merged
     * @param mixed $value
     * @return mixed
     */
    private static function customize($merged, $value, bool $exists)
    {
        // an array of objects keeps growing
        if ($exists && is_array($merged) && self::isListOfObjects($merged)) {
            return array_merge($merged, is_array($value) && array_is_list($value) ? $value : [$value]);
        }
        // an object followed by an array of objects: the object comes first
        if ($exists && self::isListOfObjects($value) && self::isObject($merged) && $merged !== []) {
            return array_merge([$merged], $value);
        }
        // other arrays (font families, shadows, …) replace
        if (is_array($value) && $value !== [] && array_is_list($value)) {
            return $value;
        }
        if ($exists && self::isObject($merged) && self::isObject($value)) {
            return self::mergeExtend($merged, $value);
        }
        return $value;
    }
}
