<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Engine;

use Hyva\TwPhp\V3\Css\NodeCodec;
use Hyva\TwPhp\Util\SafeCacheIo;

/**
 * Remembers what a candidate generated (or that it generated nothing) between builds, so rebuilds only evaluate
 * classes they have not seen. JSON on disk (a cache file is data, never code), written atomically.
 */
final class CandidateCache
{
    private const VERSION = 1;
    public const MAX_BYTES = 33554432;
    /** Rules nest at-rules inside at-rules; the codec output stays well below this. */
    private const JSON_DEPTH = 32;

    private string $file;
    /** @var array<string,mixed> */
    private array $entries = [];
    private bool $dirty = false;

    public function __construct(string $dir, string $key)
    {
        $this->file = $dir . '/g' . self::VERSION . '_' . $key . '.json';
        $d = SafeCacheIo::readJson($this->file, self::MAX_BYTES, self::JSON_DEPTH);
        if ($d !== null && ($d['v'] ?? null) === self::VERSION && is_array($d['c'] ?? null)) {
            $this->entries = $d['c'];
        }
    }

    /**
     * @return list<GenRule>|false|null null = unknown, false = known to generate nothing
     */
    public function get(string $cand)
    {
        if (!array_key_exists($cand, $this->entries)) {
            return null;
        }
        $e = $this->entries[$cand];
        if ($e === 0) {
            return false;
        }
        $rules = [];
        if (!is_array($e)) {
            unset($this->entries[$cand]);
            return null;
        }
        foreach ($e as $r) {
            // SECURITY (A08): every field is type-checked before use; a damaged or foreign entry is regenerated instead
            // of reaching the generator with unexpected types (warnings/TypeErrors, unknown layers).
            $nodes = self::wellFormed($r) ? NodeCodec::decode($r[5]) : null;
            if ($nodes === null) {
                unset($this->entries[$cand]);
                return null; // damaged entry: regenerate
            }
            $gr = new GenRule((int)$r[0], (int)$r[1], array_map('floatval', (array)$r[2]), (int)$r[3], (string)$r[4], $nodes, array_map('strval', (array)$r[6]), $r[7] === null ? null : (string)$r[7]);
            $gr->sourceId = $r[8] === null ? null : (string)$r[8];
            $gr->parallelIndex = (int)($r[9] ?? 0);
            $rules[] = $gr;
        }
        return $rules;
    }

    /** @param mixed $r */
    private static function wellFormed($r): bool
    {
        if (!is_array($r) || (count($r) !== 9 && count($r) !== 10)) {
            return false;
        }
        foreach ([0, 1, 3] as $i) {
            if (!isset($r[$i]) || !is_int($r[$i])) {
                return false;
            }
        }
        if (!in_array($r[0], [\Hyva\TwPhp\V3\Engine\Registry::BASE, \Hyva\TwPhp\V3\Engine\Registry::COMPONENTS, \Hyva\TwPhp\V3\Engine\Registry::UTILITIES, \Hyva\TwPhp\V3\Engine\Registry::VARIANTS], true)
            || !is_array($r[2]) || !is_string($r[4]) || !is_array($r[6])
            || ($r[7] !== null && !is_string($r[7])) || ($r[8] !== null && !is_string($r[8])) || (isset($r[9]) && !is_int($r[9]))) {
            return false;
        }
        foreach ($r[2] as $k) {
            if (!is_int($k) && !is_float($k)) {
                return false;
            }
        }
        foreach ($r[6] as $g) {
            if (!is_string($g)) {
                return false;
            }
        }
        return true;
    }

    /** @param list<GenRule> $rules */
    public function put(string $cand, array $rules): void
    {
        $this->dirty = true;
        if ($rules === []) {
            $this->entries[$cand] = 0;
            return;
        }
        $enc = [];
        foreach ($rules as $r) {
            $enc[] = [$r->layer, $r->parentLayer, $r->variantKey, $r->order, $r->candidate, NodeCodec::encode($r->nodes), $r->groups, $r->property, $r->sourceId, $r->parallelIndex];
        }
        $this->entries[$cand] = $enc;
    }

    public function flush(): void
    {
        if (!$this->dirty) {
            return;
        }
        $json = json_encode(['v' => self::VERSION, 'c' => $this->entries], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json !== false) {
            SafeCacheIo::write($this->file, $json, self::MAX_BYTES);
        }
        $this->dirty = false;
    }
}
