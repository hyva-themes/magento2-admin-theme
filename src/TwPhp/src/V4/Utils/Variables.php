<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Utils;

use Hyva\TwPhp\V4\ValueParser;

/** Port of `utils/variables.ts`. */
final class Variables
{
    /** @return list<string> */
    public static function extractUsedVariables(string $raw): array
    {
        $variables = [];
        self::visit(ValueParser::parse($raw), $variables);
        return $variables;
    }

    /**
     * @param list<array<string,mixed>> $nodes
     * @param list<string> $variables
     */
    private static function visit(array $nodes, array &$variables): void
    {
        foreach ($nodes as $node) {
            if ($node['kind'] !== 'function') {
                continue;
            }
            if ($node['value'] !== 'var') {
                self::visit($node['nodes'], $variables);
                continue;
            }
            self::collect($node['nodes'], $variables);
            // WalkAction.Skip: do not descend into `var()` again
        }
    }

    /**
     * @param list<array<string,mixed>> $nodes
     * @param list<string> $variables
     */
    private static function collect(array $nodes, array &$variables): void
    {
        foreach ($nodes as $child) {
            if ($child['kind'] === 'word' && strncmp($child['value'], '--', 2) === 0) {
                $variables[] = $child['value'];
            }
            if ($child['kind'] === 'function') {
                self::collect($child['nodes'], $variables);
            }
        }
    }
}
