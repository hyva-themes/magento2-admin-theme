<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\SourceMaps;

/**
 * Renders a decoded source map (see {@see SourceMap::createSourceMap()}) as a v3 "raw" source map with VLQ `mappings`,
 * the way `source-map-js`' `SourceMapGenerator` does for the mappings the engine produces (sources in order of first
 * use, consecutive identical mappings dropped, `sourcesContent` included).
 */
final class RawSourceMap
{
    private const BASE64 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';

    /**
     * @param array{file:?string,sources:list<array<string,mixed>>,mappings:list<array<string,mixed>>} $decoded
     * @return array{version:int,file?:string,sources:list<string>,sourcesContent:list<string>,names:list<string>,mappings:string}
     */
    public static function toArray(array $decoded, ?string $file = null): array
    {
        $sources = [];
        $sourcesContent = [];
        $sourceIndex = [];
        $names = [];
        $nameIndex = [];
        $unknown = 1;

        $out = '';
        $prevGenLine = 1;
        $prevGenCol = 0;
        $prevSource = 0;
        $prevOrigLine = 0;
        $prevOrigCol = 0;
        $prevName = 0;
        $prev = null;
        $first = true;

        foreach ($decoded['mappings'] as $m) {
            $gen = $m['generatedPosition'];
            $orig = $m['originalPosition'];
            $name = $m['name'] ?? null;

            // register the source (in order of first use)
            $ds = $orig !== null ? ($decoded['sources'][$orig['source']] ?? null) : null;
            $key = $orig !== null ? 's' . $orig['source'] : 'none';
            if (!isset($sourceIndex[$key])) {
                $sourceIndex[$key] = count($sources);
                $sources[] = $ds['url'] ?? '<unknown ' . $unknown++ . '>';
                $sourcesContent[] = $ds['content'] ?? '<none>';
            }
            $srcIdx = $sourceIndex[$key];

            $nameIdx = null;
            if ($name !== null) {
                if (!isset($nameIndex[$name])) {
                    $nameIndex[$name] = count($names);
                    $names[] = $name;
                }
                $nameIdx = $nameIndex[$name];
            }

            $sig = [$gen['line'], $gen['column'], $orig === null ? null : $srcIdx, $orig['line'] ?? null, $orig['column'] ?? null, $nameIdx];
            if (!$first && $sig === $prev) {
                continue;
            }

            if ($gen['line'] !== $prevGenLine) {
                $out .= str_repeat(';', $gen['line'] - $prevGenLine);
                $prevGenLine = $gen['line'];
                $prevGenCol = 0;
            } elseif (!$first) {
                $out .= ',';
            }
            $first = false;
            $prev = $sig;

            $out .= self::vlq($gen['column'] - $prevGenCol);
            $prevGenCol = $gen['column'];

            if ($orig !== null) {
                $out .= self::vlq($srcIdx - $prevSource);
                $prevSource = $srcIdx;
                $out .= self::vlq($orig['line'] - 1 - $prevOrigLine);
                $prevOrigLine = $orig['line'] - 1;
                $out .= self::vlq($orig['column'] - $prevOrigCol);
                $prevOrigCol = $orig['column'];
                if ($nameIdx !== null) {
                    $out .= self::vlq($nameIdx - $prevName);
                    $prevName = $nameIdx;
                }
            }
        }

        $map = ['version' => 3];
        $file = $file ?? $decoded['file'];
        if ($file !== null) {
            $map['file'] = $file;
        }
        $map['sources'] = $sources;
        $map['sourcesContent'] = $sourcesContent;
        $map['names'] = $names;
        $map['mappings'] = $out;

        return $map;
    }

    /** @param array{file:?string,sources:list<array<string,mixed>>,mappings:list<array<string,mixed>>} $decoded */
    public static function toJson(array $decoded, ?string $file = null): string
    {
        return (string) json_encode(self::toArray($decoded, $file), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public static function vlq(int $value): string
    {
        $v = $value < 0 ? ((-$value) << 1) | 1 : $value << 1;
        $result = '';
        do {
            $digit = $v & 31;
            $v >>= 5;
            if ($v > 0) {
                $digit |= 32;
            }
            $result .= self::BASE64[$digit];
        } while ($v > 0);
        return $result;
    }
}
