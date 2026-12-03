<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\SourceMaps;

/**
 * Port of `source-maps/line-table.ts`: turns offsets into line/column positions (`['line' => int, 'column' => int]`,
 * line is one-based, column zero-based). Offsets are BYTE offsets; columns are reported in UTF-16 code units like the
 * TypeScript (the two only differ for non-ASCII sources).
 */
final class LineTable
{
    /** @var list<int> */
    private $table;
    /** @var string */
    private $source;
    /** @var bool */
    private $ascii;

    public function __construct(string $source)
    {
        $this->source = $source;
        $table = [0];
        $pos = 0;
        while (($nl = strpos($source, "\n", $pos)) !== false) {
            $table[] = $nl + 1;
            $pos = $nl + 1;
        }
        $this->table = $table;
        $this->ascii = !preg_match('/[\x80-\xFF]/', $source);
    }

    public static function createLineTable(string $source): self
    {
        return new self($source);
    }

    /** Binary search: O(log N) in the number of lines. @return array{line:int,column:int} */
    public function find(int $offset): array
    {
        // Based on esbuild's binary search for line numbers
        $table = $this->table;
        $line = 0;
        $count = count($table);
        while ($count > 0) {
            $mid = $count >> 1;
            $i = $line + $mid;
            if ($table[$i] <= $offset) {
                $line = $i + 1;
                $count = $count - $mid - 1;
            } else {
                $count = $mid;
            }
        }

        $line -= 1;

        $start = $table[$line];
        if ($this->ascii || $offset <= $start) {
            $column = $offset - $start;
        } else {
            $column = self::utf16Length(substr($this->source, $start, $offset - $start));
        }

        return ['line' => $line + 1, 'column' => $column];
    }

    /**
     * The most likely byte offset for a position.
     *
     * @param array{line:int,column:int} $pos
     */
    public function findOffset(array $pos): int
    {
        $line = $pos['line'] - 1;
        $line = min(max($line, 0), count($this->table) - 1);

        $offsetA = $this->table[$line];
        $offsetB = $this->table[$line + 1] ?? $offsetA;

        $column = $pos['column'];
        if (!$this->ascii && $column > 0) {
            // UTF-16 units back to bytes
            $bytes = 0;
            $units = 0;
            $len = strlen($this->source);
            $i = $offsetA;
            while ($i < $len && $units < $column) {
                $b = ord($this->source[$i]);
                $n = $b < 0x80 ? 1 : ($b < 0xE0 ? 2 : ($b < 0xF0 ? 3 : 4));
                $units += $n === 4 ? 2 : 1;
                $bytes += $n;
                $i += $n;
            }
            $column = $bytes;
        }

        return min(max($offsetA + $column, 0), $offsetB);
    }

    private static function utf16Length(string $s): int
    {
        $units = 0;
        $len = strlen($s);
        for ($i = 0; $i < $len; $i++) {
            $b = ord($s[$i]);
            if ($b < 0x80 || $b >= 0xC0) {
                $units++;
                if ($b >= 0xF0) {
                    $units++;
                }
            }
        }
        return $units;
    }
}
