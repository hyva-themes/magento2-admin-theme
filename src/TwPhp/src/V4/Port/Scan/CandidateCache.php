<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Port\Scan;

use Hyva\TwPhp\Util\SafeCacheIo;

/**
 * Persistent per-file candidate cache. JSON only (a cache file is never code), atomic writes (tmp + rename), bounded
 * sizes, keyed by file path and a stat signature. A bad or foreign file is simply a miss.
 */
final class CandidateCache
{
    public const VERSION = 'oxide-4.1.17-php1';
    private const MAX_BYTES = 8388608;
    private const MAX_CANDIDATES = 200000;

    /** @var string */
    private $dir;
    /** @var bool */
    private $ready = false;

    public function __construct(string $dir)
    {
        $this->dir = rtrim($dir, '/');
    }

    public function dir(): string
    {
        return $this->dir;
    }

    private function file(string $key): string
    {
        return $this->dir . '/s4_' . md5(self::VERSION . '|' . $key) . '.json';
    }

    /** @return list<string>|null */
    public function get(string $key, string $sig): ?array
    {
        $f = $this->file($key);
        $d = SafeCacheIo::readJson($f, self::MAX_BYTES, 4);
        if ($d === null || ($d['v'] ?? null) !== self::VERSION || ($d['k'] ?? null) !== $key || ($d['s'] ?? null) !== $sig
            || !isset($d['c']) || !is_array($d['c']) || count($d['c']) > self::MAX_CANDIDATES) {
            return null;
        }
        $out = [];
        foreach ($d['c'] as $c) {
            if (!is_string($c)) {
                return null;
            }
            $out[] = $c;
        }

        return $out;
    }

    /** @param list<string> $cands */
    public function put(string $key, string $sig, array $cands): void
    {
        if (count($cands) > self::MAX_CANDIDATES) {
            return;
        }
        if (!$this->ready) {
            if (!is_dir($this->dir)) {
                @mkdir($this->dir, 0777, true);
            }
            $this->ready = is_dir($this->dir);
            if (!$this->ready) {
                return;
            }
        }
        $json = json_encode(['v' => self::VERSION, 'k' => $key, 's' => $sig, 'c' => $cands], JSON_UNESCAPED_SLASHES);
        if ($json === false || strlen($json) > self::MAX_BYTES) {
            return;
        }
        $f = $this->file($key);
        SafeCacheIo::write($f, $json, self::MAX_BYTES);
    }
}
