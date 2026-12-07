<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Rpc;

use Hyva\TwPhp\V4\SourceMaps\LineTable;

/** JSON adapter for `line-table.ts` and `createTranslationMap` of `source-map.ts`. */
final class SourceMaps
{
    /** @var array<int,LineTable> */
    private static $tables = [];
    /** @var array<int,array{LineTable,LineTable}> */
    private static $translations = [];
    /** @var int */
    private static $next = 1;

    public static function createLineTable(string $source): int
    {
        self::$tables[self::$next] = new LineTable($source);
        return self::$next++;
    }

    /** @return array{line:int,column:int} */
    public static function find(int $id, int $offset): array
    {
        return self::$tables[$id]->find($offset);
    }

    /** @param array{line:int,column:int} $pos */
    public static function findOffset(int $id, array $pos): int
    {
        return self::$tables[$id]->findOffset($pos);
    }

    public static function createTranslationMap(string $original, string $generated): int
    {
        self::$translations[self::$next] = [new LineTable($original), new LineTable($generated)];
        return self::$next++;
    }

    /**
     * @param array{int,int}|null $src [start, end]
     * @param array{int,int}|null $dst [start, end]
     * @return list<array<int,mixed>>
     */
    public static function translate(int $id, ?array $src, ?array $dst): array
    {
        if ($src === null) {
            return [];
        }
        [$original, $generated] = self::$translations[$id];

        return [[
            $original->find($src[0]),
            $original->find($src[1]),
            $dst !== null ? $generated->find($dst[0]) : null,
            $dst !== null ? $generated->find($dst[1]) : null,
        ]];
    }
}
