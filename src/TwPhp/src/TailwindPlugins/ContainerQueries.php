<?php

declare(strict_types=1);

namespace Hyva\TwPhp\TailwindPlugins;

use Hyva\TwPhp\Plugin\PluginApi;
use Hyva\TwPhp\Plugin\PluginInterface;

/**
 * Port of `@tailwindcss/container-queries`: `@container`, `@container/name` and the `@md:` / `@[400px]:` variants.
 *
 *   'plugins' => [new \Hyva\TwPhp\TailwindPlugins\ContainerQueries()],
 */
final class ContainerQueries implements PluginInterface
{
    public function config(): array
    {
        return ['theme' => ['containers' => [
            'xs' => '20rem', 'sm' => '24rem', 'md' => '28rem', 'lg' => '32rem', 'xl' => '36rem',
            '2xl' => '42rem', '3xl' => '48rem', '4xl' => '56rem', '5xl' => '64rem', '6xl' => '72rem', '7xl' => '80rem',
        ]]];
    }

    public function register(PluginApi $api): void
    {
        $values = $api->theme('containers', []);
        $api->matchUtilities([
            '@container' => static fn($value, array $ctx) => ['container-type' => $value, 'container-name' => $ctx['modifier'] ?? null],
        ], ['values' => ['DEFAULT' => 'inline-size', 'normal' => 'normal'], 'modifiers' => 'any']);

        $api->matchVariant('@', static function ($value, array $ctx = []) {
            if (!preg_match('/^(\d+\.\d+|\d+|\.\d+)\D+/', (string)$value)) {
                return [];
            }
            return '@container ' . ($ctx['modifier'] ?? '') . ' (min-width: ' . $value . ')';
        }, [
            'values' => $values,
            'sortFn' => static function (array $a, array $z): int {
                $x = (float)$a['value'];
                $y = (float)$z['value'];
                // sort the values themselves regardless of unit
                if ($x - $y !== 0.0) {
                    return $x - $y < 0 ? -1 : 1;
                }
                $aLabel = (string)($a['modifier'] ?? '');
                $zLabel = (string)($z['modifier'] ?? '');
                // empty labels go to the end
                if ($aLabel === '' && $zLabel !== '') {
                    return 1;
                }
                if ($aLabel !== '' && $zLabel === '') {
                    return -1;
                }
                // labels alphabetically, numbers naturally, independent of the machine's locale
                return strnatcasecmp($aLabel, $zLabel);
            },
        ]);
    }
}
