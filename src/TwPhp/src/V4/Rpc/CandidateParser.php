<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Rpc;

use Hyva\TwPhp\V4\Candidate;
use Hyva\TwPhp\V4\DesignSystem;
use Hyva\TwPhp\V4\Theme;

/**
 * Test harness adapter for `Hyva\TwPhp\V4\CandidateParser`: rebuilds a DesignSystem from a serialised registry
 * (`utilities` names by kind, `variants` name => kind/compoundsWith/compounds, `prefix`) with no-op compile functions.
 */
final class CandidateParser
{
    private static function designSystem(array $registry): DesignSystem
    {
        $noop = static function () {
            return [];
        };
        $theme = new Theme();
        $theme->prefix = $registry['prefix'] ?? null;
        $ds = new DesignSystem($theme);

        foreach ((array) ($registry['utilities']['static'] ?? []) as $name) {
            $ds->utilities->static((string) $name, $noop);
        }
        foreach ((array) ($registry['utilities']['functional'] ?? []) as $name) {
            $ds->utilities->functional((string) $name, $noop);
        }
        foreach ((array) ($registry['variants'] ?? []) as $name => $info) {
            $options = ['compounds' => (int) $info['compounds']];
            switch ($info['kind']) {
                case 'static':
                    $ds->variants->static((string) $name, $noop, $options);
                    break;
                case 'functional':
                    $ds->variants->functional((string) $name, $noop, $options);
                    break;
                default:
                    $ds->variants->compound((string) $name, (int) $info['compoundsWith'], $noop, $options);
            }
        }
        return $ds;
    }

    /** @return list<array<string,mixed>> */
    public static function parseCandidate(array $registry, string $raw): array
    {
        return array_map(static function (Candidate $c): array {
            return $c->toArray();
        }, self::designSystem($registry)->parseCandidate($raw));
    }

    /** @return array<string,mixed>|null */
    public static function parseVariant(array $registry, string $raw): ?array
    {
        $v = self::designSystem($registry)->parseVariant($raw);
        return $v === null ? null : $v->toArray();
    }
}
