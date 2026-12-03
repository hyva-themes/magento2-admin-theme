<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Utils;

/** Port of `utils/topological-sort.ts`. Keys are PHP array keys (strings/ints), so numeric strings become ints. */
final class TopologicalSort
{
    /**
     * @param array<array-key,iterable<array-key>> $graph node => dependencies
     * @param callable(list<array-key>,array-key):void $onCircularDependency
     * @return list<array-key>
     */
    public static function topologicalSort(array $graph, callable $onCircularDependency): array
    {
        $seen = [];
        $wip = [];
        $sorted = [];
        $path = [];

        $visit = static function ($node) use (&$visit, &$seen, &$wip, &$sorted, &$path, $graph, $onCircularDependency): void {
            if (!array_key_exists($node, $graph)) {
                return;
            }
            if (isset($seen[$node])) {
                return;
            }

            // Circular dependency detected
            if (isset($wip[$node])) {
                $onCircularDependency($path, $node);
            }

            $wip[$node] = true;

            foreach ($graph[$node] as $dependency) {
                $path[] = $node;
                $visit($dependency);
                array_pop($path);
            }

            $seen[$node] = true;
            unset($wip[$node]);

            $sorted[] = $node;
        };

        foreach ($graph as $node => $_) {
            $path = [];
            $visit($node);
        }

        return $sorted;
    }
}
