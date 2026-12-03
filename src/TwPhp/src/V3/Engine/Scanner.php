<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Engine;

use Hyva\TwPhp\V3\Config;
use Hyva\TwPhp\Util\Glob;
use Hyva\TwPhp\Util\SafeCacheIo;

/** Extracts class-name candidates from content files. Optimised for speed: PCRE-only, per-file cache. */
final class Scanner
{
    /** Byte budget of one per-file candidate cache entry (`c3_*.json`); a bigger one is neither written nor read. */
    public const MAX_CACHE_BYTES = 16777216;

    private Config $cfg;
    private ?string $cacheDir = null;
    private Extractor $extractor;

    public function __construct(Config $cfg, ?string $cacheDir = null)
    {
        $this->cfg = $cfg;
        $this->cacheDir = $cacheDir;
        if ($cacheDir !== null && !is_dir($cacheDir)) {
            @mkdir($cacheDir, 0777, true);
        }
        $this->extractor = new Extractor($cfg->separator, $cfg->prefix, $cfg->limits);
    }

    /** @return array<string,true> */
    public function scan(): array
    {
        $set = [];
        $files = $this->files();
        if (count($files) > $this->cfg->limits->maxFiles) {
            $files = array_slice($files, 0, $this->cfg->limits->maxFiles);
        }
        foreach ($files as $file) {
            if ((int)@filesize($file) > $this->cfg->limits->maxFileSize) {
                continue;
            }
            foreach ($this->fileCandidates($file) as $c) {
                $set[$c] = true;
            }
        }
        foreach ($this->rawContent() as [$raw, $ext]) {
            foreach ($this->process($raw, $ext) as $c) {
                $set[$c] = true;
            }
        }
        return $set;
    }

    private function base(): string
    {
        return $this->cfg->contentRelative && $this->cfg->path !== null ? dirname($this->cfg->path) : $this->cfg->cwd;
    }

    /** @return list<string> absolute paths */
    public function files(): array
    {
        $content = $this->cfg->content;
        if (isset($content['files']) && is_array($content['files'])) {
            $content = $content['files'];
        }
        $include = [];
        $exclude = [];
        foreach ($content as $item) {
            if (!is_string($item) || $item === '') {
                continue;
            }
            if ($item[0] === '!') {
                foreach (Glob::expand((string) substr($item, 1), $this->base()) as $f) {
                    $exclude[$f] = true;
                }
            } else {
                foreach (Glob::expand($item, $this->base()) as $f) {
                    $include[$f] = true;
                }
            }
        }
        $list = array_map('strval', array_keys(array_diff_key($include, $exclude)));
        sort($list, SORT_STRING); // deterministic order
        return $list;
    }

    /** @return list<array{0:string,1:string}> raw content and its extension */
    private function rawContent(): array
    {
        $content = $this->cfg->content;
        $out = [];
        foreach ($content as $item) {
            if (is_array($item) && isset($item['raw'])) {
                $out[] = [(string)$item['raw'], (string)($item['extension'] ?? 'html')];
            }
        }
        return $out;
    }

    /** @return list<string> */
    private function fileCandidates(string $path): array
    {
        $cacheFile = null;
        $mtime = @filemtime($path);
        $size = @filesize($path);
        if ($this->cacheDir !== null && $this->cfg->contentExtract === [] && $this->cfg->contentTransform === []) {
            $cacheFile = $this->cacheDir . '/c3_' . md5($path . '|' . $this->cfg->separator . '|' . $this->cfg->prefix) . '.json';
            // JSON only: a cache file must never be executable code; bounded read, no symlinks, small depth.
            $d = SafeCacheIo::readJson($cacheFile, self::MAX_CACHE_BYTES);
            if ($d !== null && isset($d['c']) && is_array($d['c']) && ($d['m'] ?? null) === $mtime && ($d['s'] ?? null) === $size) {
                return array_values(array_filter($d['c'], 'is_string'));
            }
        }
        $content = @file_get_contents($path);
        if ($content === false) {
            return [];
        }
        $cands = $this->process($content, strtolower((string)pathinfo($path, PATHINFO_EXTENSION)));
        if ($cacheFile !== null) {
            SafeCacheIo::write($cacheFile, (string)json_encode(['m' => $mtime, 's' => $size, 'c' => $cands]), self::MAX_CACHE_BYTES);
        }
        return $cands;
    }

    /** Applies the configured transformer and extractor for an extension (like Tailwind's content.transform/extract). */
    private function process(string $content, string $ext): array
    {
        $t = $this->cfg->contentTransform[$ext] ?? $this->cfg->contentTransform['DEFAULT'] ?? null;
        if ($t !== null) {
            $content = (string)$t($content);
        } elseif ($ext === 'svelte') {
            $content = (string)preg_replace('/(?:^|\s)class:/', ' ', $content);
        }
        $x = $this->cfg->contentExtract[$ext] ?? $this->cfg->contentExtract['DEFAULT'] ?? null;
        if ($x !== null) {
            return array_values(array_unique(array_map('strval', (array)$x($content))));
        }
        return $this->extractor->extract($content);
    }

    /** @return list<string> unique candidates found in a string (HTML, template, …) */
    public function extractFrom(string $content): array
    {
        return $this->extractor->extract($content);
    }

    /** @return list<string> candidates using the default separator and no prefix */
    public static function extract(string $content): array
    {
        return (new Extractor())->extract($content);
    }
}
