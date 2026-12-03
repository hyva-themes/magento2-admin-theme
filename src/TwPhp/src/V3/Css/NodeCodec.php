<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Css;

use Hyva\TwPhp\Css\AtRule;
use Hyva\TwPhp\Css\Decl;
use Hyva\TwPhp\Css\Node;
use Hyva\TwPhp\Css\Rule;

/** Compact JSON-safe encoding of CSS nodes (used by the candidate cache; never `serialize`/`unserialize`). */
final class NodeCodec
{
    /**
     * @param list<Node> $nodes
     * @return list<array<int,mixed>>
     */
    public static function encode(array $nodes): array
    {
        $out = [];
        foreach ($nodes as $n) {
            if ($n instanceof Decl) {
                $out[] = $n->important ? ['d', $n->prop, $n->value, 1] : ['d', $n->prop, $n->value];
            } elseif ($n instanceof Rule) {
                $out[] = ['r', $n->selector, self::encode($n->nodes)];
            } elseif ($n instanceof AtRule) {
                $out[] = ['a', $n->name, $n->params, $n->nodes === null ? null : self::encode($n->nodes)];
            }
        }
        return $out;
    }

    /**
     * @param mixed $data
     * @return list<Node>|null null when the data is malformed
     */
    public static function decode($data): ?array
    {
        if (!is_array($data)) {
            return null;
        }
        $out = [];
        foreach ($data as $e) {
            if (!is_array($e) || !isset($e[0])) {
                return null;
            }
            switch ($e[0]) {
                case 'd':
                    if (!isset($e[1], $e[2]) || !is_string($e[1]) || !is_string($e[2])) {
                        return null;
                    }
                    $out[] = new Decl($e[1], $e[2], !empty($e[3]));
                    break;
                case 'r':
                    $kids = self::decode($e[2] ?? null);
                    if ($kids === null || !isset($e[1]) || !is_string($e[1])) {
                        return null;
                    }
                    $out[] = new Rule($e[1], $kids);
                    break;
                case 'a':
                    $kids = array_key_exists(3, $e) && $e[3] !== null ? self::decode($e[3]) : null;
                    if (!isset($e[1], $e[2]) || !is_string($e[1]) || !is_string($e[2]) || (array_key_exists(3, $e) && $e[3] !== null && $kids === null)) {
                        return null;
                    }
                    $out[] = new AtRule($e[1], $e[2], $kids);
                    break;
                default:
                    return null;
            }
        }
        return $out;
    }
}
