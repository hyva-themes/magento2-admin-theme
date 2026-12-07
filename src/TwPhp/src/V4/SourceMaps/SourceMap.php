<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\SourceMaps;

use SplObjectStorage;
use Hyva\TwPhp\Util\V8Sort;
use Hyva\TwPhp\V4\Ast\Node;
use Hyva\TwPhp\V4\Source;
use Hyva\TwPhp\V4\Utils\JsString;
use Hyva\TwPhp\V4\Walk;

/**
 * Port of `source-maps/source-map.ts`.
 *
 * A "decoded" source map (ECMA-426) is a plain array:
 *   ['file' => null|string,
 *    'sources'  => list<['url' => ?string, 'content' => ?string, 'ignore' => bool]>,
 *    'mappings' => list<['originalPosition' => ?['source' => int index into `sources`, 'line' => int, 'column' => int],
 *                        'generatedPosition' => ['line' => int, 'column' => int],
 *                        'name' => ?string]>]
 * (the TypeScript holds the DecodedSource object in `originalPosition.source`; here it is its index).
 */
final class SourceMap
{
    /**
     * Builds a decoded source map from an AST whose nodes carry `src` and `dst` locations (see `AstUtil::toCss($ast, true)`).
     *
     * @param list<Node> $ast
     * @return array{file:?string,sources:list<array<string,mixed>>,mappings:list<array<string,mixed>>}
     */
    public static function createSourceMap(array $ast): array
    {
        /** @var SplObjectStorage<Source,LineTable> $lineTables */
        $lineTables = new SplObjectStorage();
        /** @var list<Source> $lineTableOrder */
        $lineTableOrder = [];
        /** @var array<int,array{url:?string,content:?string,ignore:bool}> $sourceTable object id => decoded source */
        $sourceTable = [];

        $getLineTable = static function (Source $src) use ($lineTables, &$lineTableOrder): LineTable {
            if (!isset($lineTables[$src])) {
                $lineTables[$src] = new LineTable($src->code);
                $lineTableOrder[] = $src;
            }
            return $lineTables[$src];
        };

        $mappings = [];

        $walkAst = $ast;
        Walk::walk($walkAst, static function ($node) use (&$sourceTable, $getLineTable, &$mappings) {
            if ($node->src === null || $node->dst === null) {
                return null;
            }

            /** @var Source $srcSource */
            $srcSource = $node->src[0];
            $id = spl_object_id($srcSource);
            if (!isset($sourceTable[$id])) {
                $sourceTable[$id] = ['url' => $srcSource->file, 'content' => $srcSource->code, 'ignore' => false];
            }
            $content = $sourceTable[$id]['content'];
            if ($content === null || $content === '') {
                return null;
            }

            $originalTable = $getLineTable($srcSource);
            $generatedTable = $getLineTable($node->dst[0]);

            $originalSlice = substr($content, $node->src[1], $node->src[2] - $node->src[1]);

            // Source maps only encode single locations — not multi-line ranges
            // So to properly emulate this we'll scan the original text for multiple
            // lines and create mappings for each of those lines that point to the
            // destination node (whether it spans multiple lines or not)
            //
            // This is not 100% accurate if both the source and destination preserve
            // their newlines but this only happens in the case of custom properties
            //
            // This is _good enough_
            $offset = 0;
            foreach (explode("\n", $originalSlice) as $line) {
                if (JsString::trim($line) !== '') {
                    $originalStart = $originalTable->find($node->src[1] + $offset);
                    $generatedStart = $generatedTable->find($node->dst[1]);

                    $mappings[] = [
                        'name' => null,
                        'originalPosition' => ['source' => $srcSource, 'line' => $originalStart['line'], 'column' => $originalStart['column']],
                        'generatedPosition' => $generatedStart,
                    ];
                }

                $offset += strlen($line);
                $offset += 1;
            }

            $originalEnd = $originalTable->find($node->src[2]);
            $generatedEnd = $generatedTable->find($node->dst[2]);

            $mappings[] = [
                'name' => null,
                'originalPosition' => ['source' => $srcSource, 'line' => $originalEnd['line'], 'column' => $originalEnd['column']],
                'generatedPosition' => $generatedEnd,
            ];

            return null;
        });

        // Populate
        $sources = [];
        $sourceIndex = [];
        foreach ($lineTableOrder as $source) {
            $id = spl_object_id($source);
            if (!isset($sourceTable[$id])) {
                $sourceTable[$id] = ['url' => $source->file, 'content' => $source->code, 'ignore' => false];
            }
            $sourceIndex[$id] = count($sources);
            $sources[] = $sourceTable[$id];
        }
        foreach ($mappings as &$m) {
            $m['originalPosition']['source'] = $sourceIndex[spl_object_id($m['originalPosition']['source'])];
        }
        unset($m);

        // Sort the mappings in ascending order
        $mappings = V8Sort::sort($mappings, static function (array $a, array $z): int {
            return $a['generatedPosition']['line'] - $z['generatedPosition']['line']
                ?: $a['generatedPosition']['column'] - $z['generatedPosition']['column']
                ?: ($a['originalPosition']['line'] ?? 0) - ($z['originalPosition']['line'] ?? 0)
                ?: ($a['originalPosition']['column'] ?? 0) - ($z['originalPosition']['column'] ?? 0);
        });

        return ['file' => null, 'sources' => $sources, 'mappings' => $mappings];
    }

    /**
     * Port of `createTranslationMap`: returns `function (Node $node): list<array{0:pos,1:pos,2:?pos,3:?pos}>` with
     * `[originalStart, originalEnd, generatedStart, generatedEnd]` per node (positions are `['line','column']`).
     *
     * @return \Closure(Node):list<array<int,mixed>>
     */
    public static function createTranslationMap(string $original, string $generated): \Closure
    {
        $originalTable = new LineTable($original);
        $generatedTable = new LineTable($generated);

        return static function ($node) use ($originalTable, $generatedTable): array {
            if ($node->src === null) {
                return [];
            }

            return [[
                $originalTable->find($node->src[1]),
                $originalTable->find($node->src[2]),
                $node->dst !== null ? $generatedTable->find($node->dst[1]) : null,
                $node->dst !== null ? $generatedTable->find($node->dst[2]) : null,
            ]];
        };
    }
}
