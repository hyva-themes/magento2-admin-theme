<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Plugin;

use Closure;
use Hyva\TwPhp\V3\Config;
use Hyva\TwPhp\V3\Engine\Registry;
use Hyva\TwPhp\V3\Theme\Theme;
use Hyva\TwPhp\Util\Color;
use Hyva\TwPhp\Util\Screens;
use Hyva\TwPhp\Util\Str;
use Hyva\TwPhp\Util\Types;
use Hyva\TwPhp\Plugin\PluginApi;

/**
 * Tailwind CSS v3.4 core plugins, registered in Tailwind's order (which determines
 * the order of generated CSS).
 */
final class CorePlugins
{
    private const TRANSFORM = 'translate(var(--tw-translate-x), var(--tw-translate-y)) rotate(var(--tw-rotate)) skewX(var(--tw-skew-x)) skewY(var(--tw-skew-y)) scaleX(var(--tw-scale-x)) scaleY(var(--tw-scale-y))';
    private const TRANSFORM_GPU = 'translate3d(var(--tw-translate-x), var(--tw-translate-y), 0) rotate(var(--tw-rotate)) skewX(var(--tw-skew-x)) skewY(var(--tw-skew-y)) scaleX(var(--tw-scale-x)) scaleY(var(--tw-scale-y))';
    private const FILTER = 'var(--tw-blur) var(--tw-brightness) var(--tw-contrast) var(--tw-grayscale) var(--tw-hue-rotate) var(--tw-invert) var(--tw-saturate) var(--tw-sepia) var(--tw-drop-shadow)';
    private const BACKDROP = 'var(--tw-backdrop-blur) var(--tw-backdrop-brightness) var(--tw-backdrop-contrast) var(--tw-backdrop-grayscale) var(--tw-backdrop-hue-rotate) var(--tw-backdrop-invert) var(--tw-backdrop-opacity) var(--tw-backdrop-saturate) var(--tw-backdrop-sepia)';
    private const DIVIDE_SEL = '& > :not([hidden]) ~ :not([hidden])';

    /** @return Closure(mixed):array */
    private static function pp(string ...$props): Closure
    {
        return static fn($v) => array_fill_keys($props, $v);
    }

    /** Like pp(), but comma lists become space lists (Tailwind's backwards-compatible grid/object-position handling). */
    private static function ppComma(string $prop): Closure
    {
        return static fn($v) => [$prop => is_string($v) ? implode(' ', array_map('trim', Str::splitTop($v, ','))) : $v];
    }

    /**
     * Tailwind's createUtilityPlugin groups: [all], [x, y], [s, e, t, r, b, l] (one sort offset per group).
     *
     * @return list<array<string,Closure>>
     */
    private static function sides(string $short, string $css): array
    {
        return [
            [$short => self::pp($css)],
            [
                $short . 'x' => self::pp($css . '-left', $css . '-right'),
                $short . 'y' => self::pp($css . '-top', $css . '-bottom'),
            ],
            [
                $short . 's' => self::pp($css . '-inline-start'),
                $short . 'e' => self::pp($css . '-inline-end'),
                $short . 't' => self::pp($css . '-top'),
                $short . 'r' => self::pp($css . '-right'),
                $short . 'b' => self::pp($css . '-bottom'),
                $short . 'l' => self::pp($css . '-left'),
            ],
        ];
    }

    /**
     * Keyword utilities: kv('float', ['right','left']) => .float-right{float:right}…
     * String keys map class suffix => value.
     *
     * @param array<int|string,string> $items
     * @param string|list<string> $prop one or more properties (all set to the value)
     * @return array<string,array<string,string>>
     */
    private static function kv($prop, array $items, string $prefix = ''): array
    {
        $props = (array)$prop;
        $out = [];
        foreach ($items as $k => $v) {
            $name = is_int($k) ? $v : $k;
            $decl = [];
            foreach ($props as $p) {
                $decl[$p] = $v;
            }
            $out['.' . $prefix . $name] = $decl;
        }
        return $out;
    }


    public static function register(Registry $r, Theme $theme, Config $cfg): void
    {
        $api = new PluginApi($r, $theme, $cfg);
        $on = static fn(string $n): bool => $cfg->coreEnabled($n);
        $th = static fn(string $k): array => (array)$theme->get($k, []);
        $u = static function (string $plugin, array $css, array $o = []) use ($api, $on): void {
            if ($on($plugin)) {
                $api->addUtilities($css, $o);
            }
        };
        // $fns is a prefix => fn map (one sort offset) or a list of such maps (one offset per map).
        $mu = static function (string $plugin, array $fns, array $o = []) use ($api, $on): void {
            if (!$on($plugin)) {
                return;
            }
            foreach (array_is_list($fns) ? $fns : [$fns] as $group) {
                $api->matchUtilities($group, $o);
            }
        };
                // Tailwind never exposes a bare `DEFAULT` colour as a utility (e.g. `divide`, `ring` colour).
        $colorsOf = static function (string $k) use ($th): array {
            $c = Color::flatten($th($k));
            unset($c['DEFAULT']);
            return $c;
        };
        $opVar = static fn(string $plugin, string $var): ?string => $on($plugin) ? $var : null;

        // ---- Variable defaults (emitted into the base layer only when used) ----
        $ringOpacityDefault = (string)$theme->get('ringOpacity.DEFAULT', '0.5');
        $ringDefault = $theme->get('ringColor.DEFAULT', null);
        if ($cfg->flag('respectDefaultRingColorOpacity')) {
            $ringColor = (string)$ringDefault;
        } elseif ($ringDefault === null || $ringDefault === '') {
            $ringColor = "rgb(147 197 253 / $ringOpacityDefault)";
        } else {
            $ringColor = Color::withModifier((string)$ringDefault, $ringOpacityDefault);
        }
        // Order = Tailwind's plugin order (it decides the order of the variable declarations in the base layer).
        $e = ' ';
        $r->defaults = [
            'border-spacing' => ['--tw-border-spacing-x' => '0', '--tw-border-spacing-y' => '0'],
            'transform' => [
                '--tw-translate-x' => '0', '--tw-translate-y' => '0', '--tw-rotate' => '0', '--tw-skew-x' => '0',
                '--tw-skew-y' => '0', '--tw-scale-x' => '1', '--tw-scale-y' => '1',
            ],
            'touch-action' => ['--tw-pan-x' => $e, '--tw-pan-y' => $e, '--tw-pinch-zoom' => $e],
            'scroll-snap-type' => ['--tw-scroll-snap-strictness' => 'proximity'],
            'gradient-color-stops' => ['--tw-gradient-from-position' => $e, '--tw-gradient-via-position' => $e, '--tw-gradient-to-position' => $e],
            'font-variant-numeric' => [
                '--tw-ordinal' => $e, '--tw-slashed-zero' => $e, '--tw-numeric-figure' => $e,
                '--tw-numeric-spacing' => $e, '--tw-numeric-fraction' => $e,
            ],
            'box-shadow' => [
                '--tw-ring-offset-shadow' => '0 0 #0000',
                '--tw-ring-shadow' => '0 0 #0000',
                '--tw-shadow' => '0 0 #0000',
                '--tw-shadow-colored' => '0 0 #0000',
            ],
            'ring-width' => [
                '--tw-ring-inset' => $e,
                '--tw-ring-offset-width' => (string)$theme->get('ringOffsetWidth.DEFAULT', '0px'),
                '--tw-ring-offset-color' => (string)$theme->get('ringOffsetColor.DEFAULT', '#fff'),
                '--tw-ring-color' => $ringColor,
                '--tw-ring-offset-shadow' => '0 0 #0000',
                '--tw-ring-shadow' => '0 0 #0000',
                '--tw-shadow' => '0 0 #0000',
                '--tw-shadow-colored' => '0 0 #0000',
            ],
            'filter' => [
                '--tw-blur' => $e, '--tw-brightness' => $e, '--tw-contrast' => $e, '--tw-grayscale' => $e,
                '--tw-hue-rotate' => $e, '--tw-invert' => $e, '--tw-saturate' => $e, '--tw-sepia' => $e, '--tw-drop-shadow' => $e,
            ],
            'backdrop-filter' => [
                '--tw-backdrop-blur' => $e, '--tw-backdrop-brightness' => $e, '--tw-backdrop-contrast' => $e,
                '--tw-backdrop-grayscale' => $e, '--tw-backdrop-hue-rotate' => $e, '--tw-backdrop-invert' => $e,
                '--tw-backdrop-opacity' => $e, '--tw-backdrop-saturate' => $e, '--tw-backdrop-sepia' => $e,
            ],
            'contain' => ['--tw-contain-size' => $e, '--tw-contain-layout' => $e, '--tw-contain-paint' => $e, '--tw-contain-style' => $e],
        ];

        // Like Tailwind, a group's defaults are always emitted, but only if one of its plugins is enabled.
        $groupPlugins = [
            'border-spacing' => 'borderSpacing', 'transform' => 'transform', 'touch-action' => 'touchAction',
            'scroll-snap-type' => 'scrollSnapType', 'gradient-color-stops' => 'gradientColorStops',
            'font-variant-numeric' => 'fontVariantNumeric', 'box-shadow' => 'boxShadow', 'ring-width' => 'ringWidth',
            'filter' => 'filter', 'backdrop-filter' => 'backdropFilter', 'contain' => 'contain',
        ];
        foreach ($groupPlugins as $group => $plugin) {
            if (!$on($plugin)) {
                unset($r->defaults[$group]);
            }
        }

        // ---- container (port of Tailwind's algorithm) ----
        if ($on('container')) {
            $cc = (array)$theme->get('container', []);
            $screens = Screens::normalize($cc['screens'] ?? $theme->get('screens', []));
            $minWidths = [];
            foreach ($screens as $s) {
                foreach ($s['mins'] as $m) {
                    $minWidths[] = $m;
                }
            }
            $pad = $cc['padding'] ?? null;
            $mapping = [];
            if ($pad !== null) {
                if (!is_array($pad)) {
                    $mapping[] = ['0', $pad];
                } else {
                    if (!empty($pad['DEFAULT'])) {
                        $mapping[] = ['0', $pad['DEFAULT']];
                    }
                    foreach ($minWidths as $mw) {
                        foreach ($screens as $s) {
                            foreach ($s['mins'] as $m) {
                                if ($m === $mw) {
                                    $mapping[] = [$mw, $pad[$s['name']] ?? null];
                                }
                            }
                        }
                    }
                }
            }
            $padFor = static function (string $mw) use ($mapping): array {
                foreach ($mapping as [$m, $p]) {
                    if ($m === $mw) {
                        return $p === null ? [] : ['padding-right' => $p, 'padding-left' => $p];
                    }
                }
                return [];
            };
            $base = ['width' => '100%'];
            if (!empty($cc['center'])) {
                $base['margin-right'] = 'auto';
                $base['margin-left'] = 'auto';
            }
            $css = [['.container' => $base + $padFor('0')]];
            $sorted = array_values(array_unique($minWidths));
            usort($sorted, static fn($a, $z) => (int)$a <=> (int)$z);
            foreach ($sorted as $mw) {
                $css[] = ['@media (min-width: ' . $mw . ')' => ['.container' => ['max-width' => $mw] + $padFor($mw)]];
            }
            $api->addComponents($css);
        }

        // ---- layout / box ----
        $u('accessibility', [
            '.sr-only' => [
                'position' => 'absolute', 'width' => '1px', 'height' => '1px', 'padding' => '0', 'margin' => '-1px',
                'overflow' => 'hidden', 'clip' => 'rect(0, 0, 0, 0)', 'white-space' => 'nowrap', 'border-width' => '0',
            ],
            '.not-sr-only' => [
                'position' => 'static', 'width' => 'auto', 'height' => 'auto', 'padding' => '0', 'margin' => '0',
                'overflow' => 'visible', 'clip' => 'auto', 'white-space' => 'normal',
            ],
        ]);
        $u('pointerEvents', self::kv('pointer-events', ['none', 'auto'], 'pointer-events-'));
        $u('visibility', ['.visible' => ['visibility' => 'visible'], '.invisible' => ['visibility' => 'hidden'], '.collapse' => ['visibility' => 'collapse']]);
        $u('position', self::kv('position', ['static', 'fixed', 'absolute', 'relative', 'sticky']));
        $mu('inset', [
            ['inset' => self::pp('inset')],
            ['inset-x' => self::pp('left', 'right'), 'inset-y' => self::pp('top', 'bottom')],
            [
                'start' => self::pp('inset-inline-start'),
                'end' => self::pp('inset-inline-end'),
                'top' => self::pp('top'),
                'right' => self::pp('right'),
                'bottom' => self::pp('bottom'),
                'left' => self::pp('left'),
            ],
        ], ['values' => $th('inset'), 'supportsNegativeValues' => true]);
        $u('isolation', ['.isolate' => ['isolation' => 'isolate'], '.isolation-auto' => ['isolation' => 'auto']]);
        $mu('zIndex', ['z' => self::pp('z-index')], ['values' => $th('zIndex'), 'supportsNegativeValues' => true]);
        $mu('order', ['order' => self::pp('order')], ['values' => $th('order'), 'supportsNegativeValues' => true]);
        $mu('gridColumn', ['col' => self::pp('grid-column')], ['values' => $th('gridColumn')]);
        $mu('gridColumnStart', ['col-start' => self::pp('grid-column-start')], ['values' => $th('gridColumnStart'), 'supportsNegativeValues' => true]);
        $mu('gridColumnEnd', ['col-end' => self::pp('grid-column-end')], ['values' => $th('gridColumnEnd'), 'supportsNegativeValues' => true]);
        $mu('gridRow', ['row' => self::pp('grid-row')], ['values' => $th('gridRow')]);
        $mu('gridRowStart', ['row-start' => self::pp('grid-row-start')], ['values' => $th('gridRowStart'), 'supportsNegativeValues' => true]);
        $mu('gridRowEnd', ['row-end' => self::pp('grid-row-end')], ['values' => $th('gridRowEnd'), 'supportsNegativeValues' => true]);
        $u('float', [
            '.float-start' => ['float' => 'inline-start'], '.float-end' => ['float' => 'inline-end'],
        ] + self::kv('float', ['right', 'left', 'none'], 'float-'));
        $u('clear', [
            '.clear-start' => ['clear' => 'inline-start'], '.clear-end' => ['clear' => 'inline-end'],
        ] + self::kv('clear', ['left', 'right', 'both', 'none'], 'clear-'));
        $mu('margin', self::sides('m', 'margin'), ['values' => $th('margin'), 'supportsNegativeValues' => true]);
        $u('boxSizing', ['.box-border' => ['box-sizing' => 'border-box'], '.box-content' => ['box-sizing' => 'content-box']]);
        $mu('lineClamp', ['line-clamp' => static fn($v) => [
            'overflow' => 'hidden', 'display' => '-webkit-box', '-webkit-box-orient' => 'vertical', '-webkit-line-clamp' => $v,
        ]], ['values' => $th('lineClamp')]);
        $u('lineClamp', ['.line-clamp-none' => [
            'overflow' => 'visible', 'display' => 'block', '-webkit-box-orient' => 'horizontal', '-webkit-line-clamp' => 'none',
        ]]);
        $u('display', self::kv('display', [
            'block', 'inline-block', 'inline', 'flex', 'inline-flex', 'table', 'inline-table', 'table-caption',
            'table-cell', 'table-column', 'table-column-group', 'table-footer-group', 'table-header-group',
            'table-row-group', 'table-row', 'flow-root', 'grid', 'inline-grid', 'contents', 'list-item', 'hidden' => 'none',
        ]));
        $mu('aspectRatio', ['aspect' => self::pp('aspect-ratio')], ['values' => $th('aspectRatio')]);
        $mu('size', ['size' => self::pp('width', 'height')], ['values' => $th('size')]);
        $mu('height', ['h' => self::pp('height')], ['values' => $th('height')]);
        $mu('maxHeight', ['max-h' => self::pp('max-height')], ['values' => $th('maxHeight')]);
        $mu('minHeight', ['min-h' => self::pp('min-height')], ['values' => $th('minHeight')]);
        $mu('width', ['w' => self::pp('width')], ['values' => $th('width')]);
        $mu('minWidth', ['min-w' => self::pp('min-width')], ['values' => $th('minWidth')]);
        $mu('maxWidth', ['max-w' => self::pp('max-width')], ['values' => $th('maxWidth')]);
        $mu('flex', ['flex' => self::pp('flex')], ['values' => $th('flex')]);
        $mu('flexShrink', [['flex-shrink' => self::pp('flex-shrink')], ['shrink' => self::pp('flex-shrink')]], ['values' => $th('flexShrink')]);
        $mu('flexGrow', [['flex-grow' => self::pp('flex-grow')], ['grow' => self::pp('flex-grow')]], ['values' => $th('flexGrow')]);
        $mu('flexBasis', ['basis' => self::pp('flex-basis')], ['values' => $th('flexBasis')]);
        $u('tableLayout', ['.table-auto' => ['table-layout' => 'auto'], '.table-fixed' => ['table-layout' => 'fixed']]);
        $u('captionSide', ['.caption-top' => ['caption-side' => 'top'], '.caption-bottom' => ['caption-side' => 'bottom']]);
        $u('borderCollapse', ['.border-collapse' => ['border-collapse' => 'collapse'], '.border-separate' => ['border-collapse' => 'separate']]);
        $bs = 'var(--tw-border-spacing-x) var(--tw-border-spacing-y)';
        $mu('borderSpacing', [
            'border-spacing' => static fn($v) => ['--tw-border-spacing-x' => $v, '--tw-border-spacing-y' => $v, 'border-spacing' => $bs],
            'border-spacing-x' => static fn($v) => ['--tw-border-spacing-x' => $v, 'border-spacing' => $bs],
            'border-spacing-y' => static fn($v) => ['--tw-border-spacing-y' => $v, 'border-spacing' => $bs],
        ], ['values' => $th('borderSpacing'), 'defaults' => 'border-spacing']);
        $mu('transformOrigin', ['origin' => self::pp('transform-origin')], ['values' => $th('transformOrigin')]);

        // ---- transforms ----
        $tf = self::TRANSFORM;
        $mu('translate', [
            'translate-x' => static fn($v) => ['--tw-translate-x' => $v, 'transform' => $tf],
            'translate-y' => static fn($v) => ['--tw-translate-y' => $v, 'transform' => $tf],
        ], ['values' => $th('translate'), 'supportsNegativeValues' => true, 'defaults' => 'transform']);
        $mu('rotate', ['rotate' => static fn($v) => ['--tw-rotate' => $v, 'transform' => $tf]],
            ['values' => $th('rotate'), 'supportsNegativeValues' => true, 'defaults' => 'transform']);
        $mu('skew', [
            'skew-x' => static fn($v) => ['--tw-skew-x' => $v, 'transform' => $tf],
            'skew-y' => static fn($v) => ['--tw-skew-y' => $v, 'transform' => $tf],
        ], ['values' => $th('skew'), 'supportsNegativeValues' => true, 'defaults' => 'transform']);
        $mu('scale', [
            ['scale' => static fn($v) => ['--tw-scale-x' => $v, '--tw-scale-y' => $v, 'transform' => $tf]],
            [
                'scale-x' => static fn($v) => ['--tw-scale-x' => $v, 'transform' => $tf],
                'scale-y' => static fn($v) => ['--tw-scale-y' => $v, 'transform' => $tf],
            ],
        ], ['values' => $th('scale'), 'supportsNegativeValues' => true, 'defaults' => 'transform']);
        $u('transform', [
            '.transform' => ['transform' => $tf],
            '.transform-cpu' => ['transform' => $tf],
            '.transform-gpu' => ['transform' => self::TRANSFORM_GPU],
            '.transform-none' => ['transform' => 'none'],
        ], ['defaults' => 'transform']);

        // ---- animation / interaction ----
        $kf = $th('keyframes');
        $kfPrefix = $cfg->prefix;
        $prefixName = static fn(string $name): string => Str::escapeClass($kfPrefix . $name);
        $mu('animation', ['animate' => static function ($v) use ($kf, $prefixName): array {
            $out = [];
            $names = [];
            foreach (\Hyva\TwPhp\Util\AnimationValue::parse((string)$v) as $a) {
                $name = $a['name'] ?? null;
                if ($name !== null && isset($kf[$name]) && is_array($kf[$name])) {
                    $out[] = ['@keyframes ' . $prefixName($name) => $kf[$name]];
                    $names[] = $a['value'] === $name ? $prefixName($name) : (string)preg_replace('/' . preg_quote($name, '/') . '/', $prefixName($name), $a['value'], 1);
                } else {
                    $names[] = $a['value'];
                }
            }
            $out[] = ['animation' => implode(', ', $names)];
            return $out;
        }], ['values' => $th('animation')]);
        $mu('cursor', ['cursor' => self::pp('cursor')], ['values' => $th('cursor')]);
        $ta = 'var(--tw-pan-x) var(--tw-pan-y) var(--tw-pinch-zoom)';
        $u('touchAction', [
            '.touch-auto' => ['touch-action' => 'auto'],
            '.touch-none' => ['touch-action' => 'none'],
            '.touch-pan-x' => ['--tw-pan-x' => 'pan-x', 'touch-action' => $ta],
            '.touch-pan-left' => ['--tw-pan-x' => 'pan-left', 'touch-action' => $ta],
            '.touch-pan-right' => ['--tw-pan-x' => 'pan-right', 'touch-action' => $ta],
            '.touch-pan-y' => ['--tw-pan-y' => 'pan-y', 'touch-action' => $ta],
            '.touch-pan-up' => ['--tw-pan-y' => 'pan-up', 'touch-action' => $ta],
            '.touch-pan-down' => ['--tw-pan-y' => 'pan-down', 'touch-action' => $ta],
            '.touch-pinch-zoom' => ['--tw-pinch-zoom' => 'pinch-zoom', 'touch-action' => $ta],
            '.touch-manipulation' => ['touch-action' => 'manipulation'],
        ], ['defaults' => 'touch-action']);
        $u('userSelect', [
            '.select-none' => ['-webkit-user-select' => 'none', 'user-select' => 'none'],
            '.select-text' => ['-webkit-user-select' => 'text', 'user-select' => 'text'],
            '.select-all' => ['-webkit-user-select' => 'all', 'user-select' => 'all'],
            '.select-auto' => ['-webkit-user-select' => 'auto', 'user-select' => 'auto'],
        ]);
        $u('resize', [
            '.resize-none' => ['resize' => 'none'], '.resize-y' => ['resize' => 'vertical'],
            '.resize-x' => ['resize' => 'horizontal'], '.resize' => ['resize' => 'both'],
        ]);
        $u('scrollSnapType', [
            '.snap-none' => ['scroll-snap-type' => 'none'],
            '.snap-x' => ['scroll-snap-type' => 'x var(--tw-scroll-snap-strictness)'],
            '.snap-y' => ['scroll-snap-type' => 'y var(--tw-scroll-snap-strictness)'],
            '.snap-both' => ['scroll-snap-type' => 'both var(--tw-scroll-snap-strictness)'],
            '.snap-mandatory' => ['--tw-scroll-snap-strictness' => 'mandatory'],
            '.snap-proximity' => ['--tw-scroll-snap-strictness' => 'proximity'],
        ], ['defaults' => 'scroll-snap-type']);
        $u('scrollSnapAlign', [
            '.snap-start' => ['scroll-snap-align' => 'start'], '.snap-end' => ['scroll-snap-align' => 'end'],
            '.snap-center' => ['scroll-snap-align' => 'center'], '.snap-align-none' => ['scroll-snap-align' => 'none'],
        ]);
        $u('scrollSnapStop', ['.snap-normal' => ['scroll-snap-stop' => 'normal'], '.snap-always' => ['scroll-snap-stop' => 'always']]);
        $mu('scrollMargin', self::sides('scroll-m', 'scroll-margin'), ['values' => $th('scrollMargin'), 'supportsNegativeValues' => true]);
        $mu('scrollPadding', self::sides('scroll-p', 'scroll-padding'), ['values' => $th('scrollPadding')]);
        $u('listStylePosition', ['.list-inside' => ['list-style-position' => 'inside'], '.list-outside' => ['list-style-position' => 'outside']]);
        $mu('listStyleType', ['list' => self::pp('list-style-type')], ['values' => $th('listStyleType')]);
        $mu('listStyleImage', ['list-image' => self::pp('list-style-image')], ['values' => $th('listStyleImage')]);
        $u('appearance', [
            '.appearance-none' => ['-webkit-appearance' => 'none', '-moz-appearance' => 'none', 'appearance' => 'none'],
            '.appearance-auto' => ['-webkit-appearance' => 'auto', '-moz-appearance' => 'auto', 'appearance' => 'auto'],
        ]);
        $mu('columns', ['columns' => self::pp('columns')], ['values' => $th('columns')]);
        $u('breakBefore', self::kv('break-before', ['auto', 'avoid', 'all', 'avoid-page', 'page', 'left', 'right', 'column'], 'break-before-'));
        $u('breakInside', self::kv('break-inside', ['auto', 'avoid', 'avoid-page', 'avoid-column'], 'break-inside-'));
        $u('breakAfter', self::kv('break-after', ['auto', 'avoid', 'all', 'avoid-page', 'page', 'left', 'right', 'column'], 'break-after-'));
        $mu('gridAutoColumns', ['auto-cols' => self::pp('grid-auto-columns')], ['values' => $th('gridAutoColumns')]);
        $u('gridAutoFlow', [
            '.grid-flow-row' => ['grid-auto-flow' => 'row'], '.grid-flow-col' => ['grid-auto-flow' => 'column'],
            '.grid-flow-dense' => ['grid-auto-flow' => 'dense'], '.grid-flow-row-dense' => ['grid-auto-flow' => 'row dense'],
            '.grid-flow-col-dense' => ['grid-auto-flow' => 'column dense'],
        ]);
        $mu('gridAutoRows', ['auto-rows' => self::pp('grid-auto-rows')], ['values' => $th('gridAutoRows')]);
        $mu('gridTemplateColumns', ['grid-cols' => self::ppComma('grid-template-columns')], ['values' => $th('gridTemplateColumns')]);
        $mu('gridTemplateRows', ['grid-rows' => self::ppComma('grid-template-rows')], ['values' => $th('gridTemplateRows')]);
        $u('flexDirection', [
            '.flex-row' => ['flex-direction' => 'row'], '.flex-row-reverse' => ['flex-direction' => 'row-reverse'],
            '.flex-col' => ['flex-direction' => 'column'], '.flex-col-reverse' => ['flex-direction' => 'column-reverse'],
        ]);
        $u('flexWrap', [
            '.flex-wrap' => ['flex-wrap' => 'wrap'], '.flex-wrap-reverse' => ['flex-wrap' => 'wrap-reverse'],
            '.flex-nowrap' => ['flex-wrap' => 'nowrap'],
        ]);
        $u('placeContent', self::kv('place-content', ['center', 'start', 'end', 'between' => 'space-between', 'around' => 'space-around', 'evenly' => 'space-evenly', 'baseline', 'stretch'], 'place-content-'));
        $u('placeItems', self::kv('place-items', ['start', 'end', 'center', 'baseline', 'stretch'], 'place-items-'));
        $u('alignContent', self::kv('align-content', ['normal', 'center', 'start' => 'flex-start', 'end' => 'flex-end', 'between' => 'space-between', 'around' => 'space-around', 'evenly' => 'space-evenly', 'baseline', 'stretch'], 'content-'));
        $u('alignItems', self::kv('align-items', ['start' => 'flex-start', 'end' => 'flex-end', 'center', 'baseline', 'stretch'], 'items-'));
        $u('justifyContent', self::kv('justify-content', [
            'normal', 'start' => 'flex-start', 'end' => 'flex-end', 'center', 'between' => 'space-between',
            'around' => 'space-around', 'evenly' => 'space-evenly', 'stretch',
        ], 'justify-'));
        $u('justifyItems', self::kv('justify-items', ['start', 'end', 'center', 'stretch'], 'justify-items-'));
        $mu('gap', [['gap' => self::pp('gap')], ['gap-x' => self::pp('column-gap'), 'gap-y' => self::pp('row-gap')]], ['values' => $th('gap')]);

        // space-x / space-y
        // x: right uses the reverse var, left uses (1 - reverse); y: top uses (1 - reverse), bottom uses reverse.
        $space = static fn(string $axis, string $first, string $second, bool $firstReversed): Closure => static function ($v) use ($axis, $first, $second, $firstReversed): array {
            $v = $v === '0' ? '0px' : $v;
            $rev = "var(--tw-space-$axis-reverse)";
            $inv = "calc(1 - var(--tw-space-$axis-reverse))";
            return [self::DIVIDE_SEL => [
                "--tw-space-$axis-reverse" => '0',
                $first => "calc($v * " . ($firstReversed ? $rev : $inv) . ')',
                $second => "calc($v * " . ($firstReversed ? $inv : $rev) . ')',
            ]];
        };
        $mu('space', [
            'space-x' => $space('x', 'margin-right', 'margin-left', true),
            'space-y' => $space('y', 'margin-top', 'margin-bottom', false),
        ], ['values' => $th('space'), 'supportsNegativeValues' => true]);
        $u('space', [
            '.space-y-reverse' => [self::DIVIDE_SEL => ['--tw-space-y-reverse' => '1']],
            '.space-x-reverse' => [self::DIVIDE_SEL => ['--tw-space-x-reverse' => '1']],
        ]);

        // divide
        $divide = static fn(string $axis, string $first, string $second, bool $firstReversed): Closure => static function ($v) use ($axis, $first, $second, $firstReversed): array {
            $v = $v === '0' ? '0px' : $v;
            $rev = "var(--tw-divide-$axis-reverse)";
            $inv = "calc(1 - var(--tw-divide-$axis-reverse))";
            return [self::DIVIDE_SEL => [
                "--tw-divide-$axis-reverse" => '0',
                $first => "calc($v * " . ($firstReversed ? $rev : $inv) . ')',
                $second => "calc($v * " . ($firstReversed ? $inv : $rev) . ')',
            ]];
        };
        $mu('divideWidth', [
            'divide-x' => $divide('x', 'border-right-width', 'border-left-width', true),
            'divide-y' => $divide('y', 'border-top-width', 'border-bottom-width', false),
        ], ['values' => $th('divideWidth'), 'type' => ['line-width', 'length', 'any']]);
        $u('divideWidth', [
            '.divide-y-reverse' => [self::DIVIDE_SEL => ['--tw-divide-y-reverse' => '1']],
            '.divide-x-reverse' => [self::DIVIDE_SEL => ['--tw-divide-x-reverse' => '1']],
        ]);
        $divStyles = [];
        foreach (['solid', 'dashed', 'dotted', 'double', 'none'] as $s) {
            $divStyles[".divide-$s"] = [self::DIVIDE_SEL => ['border-style' => $s]];
        }
        $u('divideStyle', $divStyles);
        $dvVar = $opVar('divideOpacity', '--tw-divide-opacity');
        $mu('divideColor', ['divide' => static fn($v, $c) => [
            self::DIVIDE_SEL => Color::utility('border-color', (string)$v, $dvVar, $c['modifier']),
        ]], ['values' => $colorsOf('divideColor'), 'type' => ['color', 'any']]);
        $mu('divideOpacity', ['divide-opacity' => static fn($v) => [self::DIVIDE_SEL => ['--tw-divide-opacity' => $v]]], ['values' => $th('divideOpacity')]);

        $u('placeSelf', self::kv('place-self', ['auto', 'start', 'end', 'center', 'stretch'], 'place-self-'));
        $u('alignSelf', self::kv('align-self', ['auto', 'start' => 'flex-start', 'end' => 'flex-end', 'center', 'stretch', 'baseline'], 'self-'));
        $u('justifySelf', self::kv('justify-self', ['auto', 'start', 'end', 'center', 'stretch'], 'justify-self-'));
        $overflow = self::kv('overflow', ['auto', 'hidden', 'clip', 'visible', 'scroll'], 'overflow-');
        foreach (['auto', 'hidden', 'clip', 'visible', 'scroll'] as $v) {
            $overflow['.overflow-x-' . $v] = ['overflow-x' => $v];
            $overflow['.overflow-y-' . $v] = ['overflow-y' => $v];
        }
        $u('overflow', $overflow);
        $u('overscrollBehavior', self::kv('overscroll-behavior', ['auto', 'contain', 'none'], 'overscroll-')
            + self::kv('overscroll-behavior-y', ['auto', 'contain', 'none'], 'overscroll-y-')
            + self::kv('overscroll-behavior-x', ['auto', 'contain', 'none'], 'overscroll-x-'));
        $u('scrollBehavior', ['.scroll-auto' => ['scroll-behavior' => 'auto'], '.scroll-smooth' => ['scroll-behavior' => 'smooth']]);
        $u('textOverflow', [
            '.truncate' => ['overflow' => 'hidden', 'text-overflow' => 'ellipsis', 'white-space' => 'nowrap'],
            '.overflow-ellipsis' => ['text-overflow' => 'ellipsis'],
            '.text-ellipsis' => ['text-overflow' => 'ellipsis'],
            '.text-clip' => ['text-overflow' => 'clip'],
        ]);
        $u('hyphens', [
            '.hyphens-none' => ['-webkit-hyphens' => 'none', 'hyphens' => 'none'],
            '.hyphens-manual' => ['-webkit-hyphens' => 'manual', 'hyphens' => 'manual'],
            '.hyphens-auto' => ['-webkit-hyphens' => 'auto', 'hyphens' => 'auto'],
        ]);
        $u('whitespace', self::kv('white-space', ['normal', 'nowrap', 'pre', 'pre-line', 'pre-wrap', 'break-spaces'], 'whitespace-'));
        $u('textWrap', [
            '.text-wrap' => ['text-wrap' => 'wrap'], '.text-nowrap' => ['text-wrap' => 'nowrap'],
            '.text-balance' => ['text-wrap' => 'balance'], '.text-pretty' => ['text-wrap' => 'pretty'],
        ]);
        $u('wordBreak', [
            '.break-normal' => ['overflow-wrap' => 'normal', 'word-break' => 'normal'],
            '.break-words' => ['overflow-wrap' => 'break-word'],
            '.break-all' => ['word-break' => 'break-all'],
            '.break-keep' => ['word-break' => 'keep-all'],
        ]);

        // ---- borders ----
        $mu('borderRadius', [
            ['rounded' => self::pp('border-radius')],
            [
                'rounded-s' => self::pp('border-start-start-radius', 'border-end-start-radius'),
                'rounded-e' => self::pp('border-start-end-radius', 'border-end-end-radius'),
                'rounded-t' => self::pp('border-top-left-radius', 'border-top-right-radius'),
                'rounded-r' => self::pp('border-top-right-radius', 'border-bottom-right-radius'),
                'rounded-b' => self::pp('border-bottom-right-radius', 'border-bottom-left-radius'),
                'rounded-l' => self::pp('border-top-left-radius', 'border-bottom-left-radius'),
            ],
            [
                'rounded-ss' => self::pp('border-start-start-radius'),
                'rounded-se' => self::pp('border-start-end-radius'),
                'rounded-ee' => self::pp('border-end-end-radius'),
                'rounded-es' => self::pp('border-end-start-radius'),
                'rounded-tl' => self::pp('border-top-left-radius'),
                'rounded-tr' => self::pp('border-top-right-radius'),
                'rounded-br' => self::pp('border-bottom-right-radius'),
                'rounded-bl' => self::pp('border-bottom-left-radius'),
            ],
        ], ['values' => $th('borderRadius')]);
        $mu('borderWidth', [
            ['border' => self::pp('border-width')],
            ['border-x' => self::pp('border-left-width', 'border-right-width'), 'border-y' => self::pp('border-top-width', 'border-bottom-width')],
            [
                'border-s' => self::pp('border-inline-start-width'),
                'border-e' => self::pp('border-inline-end-width'),
                'border-t' => self::pp('border-top-width'),
                'border-r' => self::pp('border-right-width'),
                'border-b' => self::pp('border-bottom-width'),
                'border-l' => self::pp('border-left-width'),
            ],
        ], ['values' => $th('borderWidth'), 'type' => ['line-width', 'length']]);
        $u('borderStyle', self::kv('border-style', ['solid', 'dashed', 'dotted', 'double', 'hidden', 'none'], 'border-'));
        $bVar = $opVar('borderOpacity', '--tw-border-opacity');
        $bc = static fn(string ...$props): Closure => static fn($v, $c) => Color::utility($props, (string)$v, $bVar, $c['modifier']);
        $mu('borderColor', [
            ['border' => $bc('border-color')],
            ['border-x' => $bc('border-left-color', 'border-right-color'), 'border-y' => $bc('border-top-color', 'border-bottom-color')],
            [
                'border-s' => $bc('border-inline-start-color'),
                'border-e' => $bc('border-inline-end-color'),
                'border-t' => $bc('border-top-color'),
                'border-r' => $bc('border-right-color'),
                'border-b' => $bc('border-bottom-color'),
                'border-l' => $bc('border-left-color'),
            ],
        ], ['values' => $colorsOf('borderColor'), 'type' => ['color', 'any']]);
        $mu('borderOpacity', ['border-opacity' => self::pp('--tw-border-opacity')], ['values' => $th('borderOpacity')]);

        // ---- backgrounds ----
        $bgVar = $opVar('backgroundOpacity', '--tw-bg-opacity');
        $mu('backgroundColor', ['bg' => static fn($v, $c) => Color::utility('background-color', (string)$v, $bgVar, $c['modifier'])],
            ['values' => $colorsOf('backgroundColor'), 'type' => ['color', 'any']]);
        $mu('backgroundOpacity', ['bg-opacity' => self::pp('--tw-bg-opacity')], ['values' => $th('backgroundOpacity')]);
        $mu('backgroundImage', ['bg' => self::pp('background-image')], ['values' => $th('backgroundImage'), 'type' => ['lookup', 'image', 'url']]);
        $stopColor = static fn($v, $c): string => $c['modifier'] !== null ? Color::withModifier((string)$v, $c['modifier']) : Color::plain((string)$v);
        $stopsOpts = ['values' => $colorsOf('gradientColorStops'), 'type' => ['color', 'any'], 'defaults' => 'gradient-color-stops'];
        $posOpts = ['values' => $th('gradientColorStopPositions'), 'type' => ['length', 'percentage'], 'defaults' => 'gradient-color-stops'];
        // Tailwind registers: from, from-position, via, via-position, to, to-position.
        $mu('gradientColorStops', ['from' => static fn($v, $c) => [
            '--tw-gradient-from' => $stopColor($v, $c) . ' var(--tw-gradient-from-position)',
            '--tw-gradient-to' => Color::transparentTo((string)$v) . ' var(--tw-gradient-to-position)',
            '--tw-gradient-stops' => 'var(--tw-gradient-from), var(--tw-gradient-to)',
        ]], $stopsOpts);
        $mu('gradientColorStops', ['from' => self::pp('--tw-gradient-from-position')], $posOpts);
        $mu('gradientColorStops', ['via' => static fn($v, $c) => [
            '--tw-gradient-to' => Color::transparentTo((string)$v) . ' var(--tw-gradient-to-position)',
            '--tw-gradient-stops' => 'var(--tw-gradient-from), ' . $stopColor($v, $c) . ' var(--tw-gradient-via-position), var(--tw-gradient-to)',
        ]], $stopsOpts);
        $mu('gradientColorStops', ['via' => self::pp('--tw-gradient-via-position')], $posOpts);
        $mu('gradientColorStops', ['to' => static fn($v, $c) => [
            '--tw-gradient-to' => $stopColor($v, $c) . ' var(--tw-gradient-to-position)',
        ]], $stopsOpts);
        $mu('gradientColorStops', ['to' => self::pp('--tw-gradient-to-position')], $posOpts);
        $u('boxDecorationBreak', [
            '.decoration-slice' => ['-webkit-box-decoration-break' => 'slice', 'box-decoration-break' => 'slice'],
            '.decoration-clone' => ['-webkit-box-decoration-break' => 'clone', 'box-decoration-break' => 'clone'],
            '.box-decoration-slice' => ['-webkit-box-decoration-break' => 'slice', 'box-decoration-break' => 'slice'],
            '.box-decoration-clone' => ['-webkit-box-decoration-break' => 'clone', 'box-decoration-break' => 'clone'],
        ]);
        $mu('backgroundSize', ['bg' => self::pp('background-size')], ['values' => $th('backgroundSize'), 'type' => ['lookup', 'length', 'percentage', 'size']]);
        $u('backgroundAttachment', self::kv('background-attachment', ['fixed', 'local', 'scroll'], 'bg-'));
        $u('backgroundClip', [
            '.bg-clip-border' => ['background-clip' => 'border-box'], '.bg-clip-padding' => ['background-clip' => 'padding-box'],
            '.bg-clip-content' => ['background-clip' => 'content-box'],
            '.bg-clip-text' => ['-webkit-background-clip' => 'text', 'background-clip' => 'text'],
        ]);
        $mu('backgroundPosition', ['bg' => self::pp('background-position')], ['values' => $th('backgroundPosition'), 'type' => ['lookup', 'position!']]);
        $u('backgroundRepeat', [
            '.bg-repeat' => ['background-repeat' => 'repeat'], '.bg-no-repeat' => ['background-repeat' => 'no-repeat'],
            '.bg-repeat-x' => ['background-repeat' => 'repeat-x'], '.bg-repeat-y' => ['background-repeat' => 'repeat-y'],
            '.bg-repeat-round' => ['background-repeat' => 'round'], '.bg-repeat-space' => ['background-repeat' => 'space'],
        ]);
        $u('backgroundOrigin', [
            '.bg-origin-border' => ['background-origin' => 'border-box'], '.bg-origin-padding' => ['background-origin' => 'padding-box'],
            '.bg-origin-content' => ['background-origin' => 'content-box'],
        ]);

        // ---- svg / object / padding / text ----
        $mu('fill', ['fill' => static fn($v, $c) => Color::utility('fill', (string)$v, null, $c['modifier'])],
            ['values' => $colorsOf('fill'), 'type' => ['color', 'any']]);
        $mu('stroke', ['stroke' => static fn($v, $c) => Color::utility('stroke', (string)$v, null, $c['modifier'])],
            ['values' => $colorsOf('stroke'), 'type' => ['color', 'url', 'any']]);
        $mu('strokeWidth', ['stroke' => self::pp('stroke-width')], ['values' => $th('strokeWidth'), 'type' => ['length', 'number', 'percentage']]);
        $u('objectFit', self::kv('object-fit', ['contain', 'cover', 'fill', 'none', 'scale-down'], 'object-'));
        $mu('objectPosition', ['object' => self::ppComma('object-position')], ['values' => $th('objectPosition')]);
        $mu('padding', self::sides('p', 'padding'), ['values' => $th('padding')]);
        $u('textAlign', self::kv('text-align', ['left', 'center', 'right', 'justify', 'start', 'end'], 'text-'));
        $mu('textIndent', ['indent' => self::pp('text-indent')], ['values' => $th('textIndent'), 'supportsNegativeValues' => true]);
        $u('verticalAlign', self::kv('vertical-align', ['baseline', 'top', 'middle', 'bottom', 'text-top', 'text-bottom', 'sub', 'super'], 'align-'));
        $mu('verticalAlign', ['align' => self::pp('vertical-align')], ['values' => []]);
        $mu('fontFamily', ['font' => static function ($v): array {
            $fam = $v;
            $opts = [];
            if (is_array($v) && count($v) === 2 && is_array($v[1]) && !array_is_list($v[1])) {
                [$fam, $opts] = $v;
            }
            $out = ['font-family' => is_array($fam) ? implode(', ', $fam) : (string)$fam];
            if (isset($opts['fontFeatureSettings'])) {
                $out['font-feature-settings'] = $opts['fontFeatureSettings'];
            }
            if (isset($opts['fontVariationSettings'])) {
                $out['font-variation-settings'] = $opts['fontVariationSettings'];
            }
            return $out;
        }], ['values' => $th('fontFamily'), 'type' => ['lookup', 'generic-name', 'family-name']]);
        $mu('fontSize', ['text' => static function ($v, $c): array {
            [$size, $opts] = is_array($v) ? [$v[0], $v[1] ?? []] : [$v, []];
            if (!is_array($opts)) {
                $opts = ['lineHeight' => $opts];
            }
            $out = ['font-size' => $size];
            $lh = $c['modifier'] ?? ($opts['lineHeight'] ?? null);
            if ($lh !== null) {
                $out['line-height'] = $lh;
            }
            if (isset($opts['letterSpacing'])) {
                $out['letter-spacing'] = $opts['letterSpacing'];
            }
            if (isset($opts['fontWeight'])) {
                $out['font-weight'] = $opts['fontWeight'];
            }
            return $out;
        }], [
            'values' => $th('fontSize'),
            'type' => ['absolute-size', 'relative-size', 'length', 'percentage'],
            'modifiers' => $th('lineHeight'),
        ]);
        $mu('fontWeight', ['font' => self::pp('font-weight')], ['values' => $th('fontWeight'), 'type' => ['lookup', 'number', 'any']]);
        $u('textTransform', [
            '.uppercase' => ['text-transform' => 'uppercase'], '.lowercase' => ['text-transform' => 'lowercase'],
            '.capitalize' => ['text-transform' => 'capitalize'], '.normal-case' => ['text-transform' => 'none'],
        ]);
        $u('fontStyle', ['.italic' => ['font-style' => 'italic'], '.not-italic' => ['font-style' => 'normal']]);
        $fvn = 'var(--tw-ordinal) var(--tw-slashed-zero) var(--tw-numeric-figure) var(--tw-numeric-spacing) var(--tw-numeric-fraction)';
        $u('fontVariantNumeric', [
            '.normal-nums' => ['font-variant-numeric' => 'normal'],
            '.ordinal' => ['--tw-ordinal' => 'ordinal', 'font-variant-numeric' => $fvn],
            '.slashed-zero' => ['--tw-slashed-zero' => 'slashed-zero', 'font-variant-numeric' => $fvn],
            '.lining-nums' => ['--tw-numeric-figure' => 'lining-nums', 'font-variant-numeric' => $fvn],
            '.oldstyle-nums' => ['--tw-numeric-figure' => 'oldstyle-nums', 'font-variant-numeric' => $fvn],
            '.proportional-nums' => ['--tw-numeric-spacing' => 'proportional-nums', 'font-variant-numeric' => $fvn],
            '.tabular-nums' => ['--tw-numeric-spacing' => 'tabular-nums', 'font-variant-numeric' => $fvn],
            '.diagonal-fractions' => ['--tw-numeric-fraction' => 'diagonal-fractions', 'font-variant-numeric' => $fvn],
            '.stacked-fractions' => ['--tw-numeric-fraction' => 'stacked-fractions', 'font-variant-numeric' => $fvn],
        ], ['defaults' => 'font-variant-numeric']);
        $mu('lineHeight', ['leading' => self::pp('line-height')], ['values' => $th('lineHeight')]);
        $mu('letterSpacing', ['tracking' => self::pp('letter-spacing')], ['values' => $th('letterSpacing'), 'supportsNegativeValues' => true]);
        $txVar = $opVar('textOpacity', '--tw-text-opacity');
        $mu('textColor', ['text' => static fn($v, $c) => Color::utility('color', (string)$v, $txVar, $c['modifier'])],
            ['values' => $colorsOf('textColor'), 'type' => ['color', 'any']]);
        $mu('textOpacity', ['text-opacity' => self::pp('--tw-text-opacity')], ['values' => $th('textOpacity')]);
        $u('textDecoration', [
            '.underline' => ['text-decoration-line' => 'underline'], '.overline' => ['text-decoration-line' => 'overline'],
            '.line-through' => ['text-decoration-line' => 'line-through'], '.no-underline' => ['text-decoration-line' => 'none'],
        ]);
        $mu('textDecorationColor', ['decoration' => static fn($v, $c) => Color::utility('text-decoration-color', (string)$v, null, $c['modifier'])],
            ['values' => $colorsOf('textDecorationColor'), 'type' => ['color', 'any']]);
        $u('textDecorationStyle', self::kv('text-decoration-style', ['solid', 'double', 'dotted', 'dashed', 'wavy'], 'decoration-'));
        $mu('textDecorationThickness', ['decoration' => self::pp('text-decoration-thickness')],
            ['values' => $th('textDecorationThickness'), 'type' => ['length', 'percentage']]);
        $mu('textUnderlineOffset', ['underline-offset' => self::pp('text-underline-offset')], ['values' => $th('textUnderlineOffset'), 'type' => ['length', 'percentage', 'any']]);
        $u('fontSmoothing', [
            '.antialiased' => ['-webkit-font-smoothing' => 'antialiased', '-moz-osx-font-smoothing' => 'grayscale'],
            '.subpixel-antialiased' => ['-webkit-font-smoothing' => 'auto', '-moz-osx-font-smoothing' => 'auto'],
        ]);
        $phVar = $opVar('placeholderOpacity', '--tw-placeholder-opacity');
        $mu('placeholderColor', ['placeholder' => static fn($v, $c) => [
            '&::placeholder' => Color::utility('color', (string)$v, $phVar, $c['modifier']),
        ]], ['values' => $colorsOf('placeholderColor'), 'type' => ['color', 'any']]);
        $mu('placeholderOpacity', ['placeholder-opacity' => static fn($v) => ['&::placeholder' => ['--tw-placeholder-opacity' => $v]]],
            ['values' => $th('placeholderOpacity')]);
        $mu('caretColor', ['caret' => static fn($v, $c) => Color::utility('caret-color', (string)$v, null, $c['modifier'])],
            ['values' => $colorsOf('caretColor'), 'type' => ['color', 'any']]);
        $mu('accentColor', ['accent' => static fn($v, $c) => Color::utility('accent-color', (string)$v, null, $c['modifier'])],
            ['values' => $colorsOf('accentColor'), 'type' => ['color', 'any']]);
        $mu('opacity', ['opacity' => self::pp('opacity')], ['values' => $th('opacity')]);

        $blend = ['normal', 'multiply', 'screen', 'overlay', 'darken', 'lighten', 'color-dodge', 'color-burn', 'hard-light', 'soft-light', 'difference', 'exclusion', 'hue', 'saturation', 'color', 'luminosity'];
        $u('backgroundBlendMode', self::kv('background-blend-mode', $blend, 'bg-blend-'));
        $u('mixBlendMode', self::kv('mix-blend-mode', array_merge($blend, ['plus-darker', 'plus-lighter']), 'mix-blend-'));

        // ---- shadows / outline / ring ----
        $shadowDecl = 'var(--tw-ring-offset-shadow, 0 0 #0000), var(--tw-ring-shadow, 0 0 #0000), var(--tw-shadow)';
        $mu('boxShadow', ['shadow' => static function ($v) use ($shadowDecl): array {
            $v = is_array($v) ? implode(', ', $v) : (string)$v;
            if ($v === 'none') {
                return ['--tw-shadow' => '0 0 #0000', '--tw-shadow-colored' => '0 0 #0000', 'box-shadow' => $shadowDecl];
            }
            $shadows = Types::parseBoxShadow($v);
            foreach ($shadows as $i => $sh) {
                if ($sh['valid']) {
                    $shadows[$i]['color'] = 'var(--tw-shadow-color)';
                }
            }
            return ['--tw-shadow' => $v, '--tw-shadow-colored' => Types::formatBoxShadow($shadows), 'box-shadow' => $shadowDecl];
        }], ['values' => $th('boxShadow'), 'type' => ['shadow'], 'defaults' => 'box-shadow']);
        $mu('boxShadowColor', ['shadow' => static fn($v, $c) => Color::utility('--tw-shadow-color', (string)$v, null, $c['modifier'])
            + ['--tw-shadow' => 'var(--tw-shadow-colored)']],
            ['values' => $colorsOf('boxShadowColor'), 'type' => ['color', 'any']]);
        $u('outlineStyle', [
            '.outline-none' => ['outline' => '2px solid transparent', 'outline-offset' => '2px'],
            '.outline' => ['outline-style' => 'solid'],
            '.outline-dashed' => ['outline-style' => 'dashed'],
            '.outline-dotted' => ['outline-style' => 'dotted'],
            '.outline-double' => ['outline-style' => 'double'],
        ]);
        $mu('outlineWidth', ['outline' => self::pp('outline-width')], ['values' => $th('outlineWidth'), 'type' => ['length', 'number', 'percentage']]);
        $mu('outlineOffset', ['outline-offset' => self::pp('outline-offset')], ['values' => $th('outlineOffset'), 'type' => ['length', 'number', 'percentage', 'any'], 'supportsNegativeValues' => true]);
        $mu('outlineColor', ['outline' => static fn($v, $c) => Color::utility('outline-color', (string)$v, null, $c['modifier'])],
            ['values' => $colorsOf('outlineColor'), 'type' => ['color', 'any']]);
        $mu('ringWidth', ['ring' => static fn($v) => [
            '--tw-ring-offset-shadow' => 'var(--tw-ring-inset) 0 0 0 var(--tw-ring-offset-width) var(--tw-ring-offset-color)',
            '--tw-ring-shadow' => "var(--tw-ring-inset) 0 0 0 calc($v + var(--tw-ring-offset-width)) var(--tw-ring-color)",
            'box-shadow' => 'var(--tw-ring-offset-shadow), var(--tw-ring-shadow), var(--tw-shadow, 0 0 #0000)',
        ]], ['values' => $th('ringWidth'), 'type' => 'length', 'defaults' => 'ring-width']);
        $u('ringWidth', ['.ring-inset' => ['--tw-ring-inset' => 'inset']], ['defaults' => 'ring-width']);
        $rVar = $opVar('ringOpacity', '--tw-ring-opacity');
        $mu('ringColor', ['ring' => static fn($v, $c) => Color::utility('--tw-ring-color', (string)$v, $rVar, $c['modifier'])],
            ['values' => $colorsOf('ringColor'), 'type' => ['color', 'any']]);
        $mu('ringOpacity', ['ring-opacity' => self::pp('--tw-ring-opacity')], ['values' => $th('ringOpacity'), 'filterDefault' => !$cfg->flag('respectDefaultRingColorOpacity')]);
        $mu('ringOffsetWidth', ['ring-offset' => self::pp('--tw-ring-offset-width')], ['values' => $th('ringOffsetWidth'), 'type' => 'length']);
        $mu('ringOffsetColor', ['ring-offset' => static fn($v, $c) => Color::utility('--tw-ring-offset-color', (string)$v, null, $c['modifier'])],
            ['values' => $colorsOf('ringOffsetColor'), 'type' => ['color', 'any']]);

        // ---- filters ----
        $filter = self::FILTER;
        $mu('blur', ['blur' => static fn($v) => ['--tw-blur' => $v === '' ? ' ' : "blur($v)", 'filter' => $filter]],
            ['values' => $th('blur'), 'defaults' => 'filter']);
        $fn = static fn(string $var, string $fnName, string $css): Closure => static fn($v) => ["--tw-$var" => "$fnName($v)", $css => $css === 'filter' ? self::FILTER : self::BACKDROP];
        foreach ([['brightness', 'brightness'], ['contrast', 'contrast']] as [$p, $name]) {
            $mu($p, [$name => $fn($name, $name, 'filter')], ['values' => $th($p), 'defaults' => 'filter']);
        }
        $mu('dropShadow', ['drop-shadow' => static function ($v) use ($filter): array {
            $list = array_map(static fn($s) => "drop-shadow($s)", (array)$v);
            return ['--tw-drop-shadow' => implode(' ', $list), 'filter' => $filter];
        }], ['values' => $th('dropShadow'), 'defaults' => 'filter']);
        foreach ([['grayscale', 'grayscale', false], ['hueRotate', 'hue-rotate', true], ['invert', 'invert', false], ['saturate', 'saturate', false], ['sepia', 'sepia', false]] as [$p, $name, $neg]) {
            $mu($p, [$name => $fn($name, $name, 'filter')], ['values' => $th($p), 'defaults' => 'filter', 'supportsNegativeValues' => $neg]);
        }
        $u('filter', ['.filter' => ['filter' => $filter], '.filter-none' => ['filter' => 'none']], ['defaults' => 'filter']);

        $bf = self::BACKDROP;
        $bdFn = static fn(string $name): Closure => static fn($v) => [
            "--tw-backdrop-$name" => "$name($v)", '-webkit-backdrop-filter' => $bf, 'backdrop-filter' => $bf,
        ];
        $mu('backdropBlur', ['backdrop-blur' => static fn($v) => [
            '--tw-backdrop-blur' => $v === '' ? ' ' : "blur($v)", '-webkit-backdrop-filter' => $bf, 'backdrop-filter' => $bf,
        ]], ['values' => $th('backdropBlur'), 'defaults' => 'backdrop-filter']);
        $mu('backdropBrightness', ['backdrop-brightness' => $bdFn('brightness')], ['values' => $th('backdropBrightness'), 'defaults' => 'backdrop-filter']);
        $mu('backdropContrast', ['backdrop-contrast' => $bdFn('contrast')], ['values' => $th('backdropContrast'), 'defaults' => 'backdrop-filter']);
        $mu('backdropGrayscale', ['backdrop-grayscale' => $bdFn('grayscale')], ['values' => $th('backdropGrayscale'), 'defaults' => 'backdrop-filter']);
        $mu('backdropHueRotate', ['backdrop-hue-rotate' => $bdFn('hue-rotate')], ['values' => $th('backdropHueRotate'), 'defaults' => 'backdrop-filter', 'supportsNegativeValues' => true]);
        $mu('backdropInvert', ['backdrop-invert' => $bdFn('invert')], ['values' => $th('backdropInvert'), 'defaults' => 'backdrop-filter']);
        $mu('backdropOpacity', ['backdrop-opacity' => $bdFn('opacity')], ['values' => $th('backdropOpacity'), 'defaults' => 'backdrop-filter']);
        $mu('backdropSaturate', ['backdrop-saturate' => $bdFn('saturate')], ['values' => $th('backdropSaturate'), 'defaults' => 'backdrop-filter']);
        $mu('backdropSepia', ['backdrop-sepia' => $bdFn('sepia')], ['values' => $th('backdropSepia'), 'defaults' => 'backdrop-filter']);
        $u('backdropFilter', [
            '.backdrop-filter' => ['-webkit-backdrop-filter' => $bf, 'backdrop-filter' => $bf],
            '.backdrop-filter-none' => ['-webkit-backdrop-filter' => 'none', 'backdrop-filter' => 'none'],
        ], ['defaults' => 'backdrop-filter']);

        // ---- transitions ----
        $timing = $th('transitionTimingFunction');
        $duration = $th('transitionDuration');
        $mu('transitionProperty', ['transition' => static function ($v) use ($timing, $duration): array {
            if ($v === 'none') {
                return ['transition-property' => 'none'];
            }
            return [
                'transition-property' => $v,
                'transition-timing-function' => $timing['DEFAULT'] ?? 'cubic-bezier(0.4, 0, 0.2, 1)',
                'transition-duration' => $duration['DEFAULT'] ?? '150ms',
            ];
        }], ['values' => $th('transitionProperty')]);
        $mu('transitionDelay', ['delay' => self::pp('transition-delay')], ['values' => $th('transitionDelay'), 'filterDefault' => true]);
        $mu('transitionDuration', ['duration' => self::pp('transition-duration')], ['values' => $th('transitionDuration'), 'filterDefault' => true]);
        $mu('transitionTimingFunction', ['ease' => self::pp('transition-timing-function')], ['values' => $th('transitionTimingFunction'), 'filterDefault' => true]);
        $mu('willChange', ['will-change' => self::pp('will-change')], ['values' => $th('willChange')]);
        $containValue = 'var(--tw-contain-size) var(--tw-contain-layout) var(--tw-contain-paint) var(--tw-contain-style)';
        $u('contain', [
            '.contain-none' => ['contain' => 'none'],
            '.contain-content' => ['contain' => 'content'],
            '.contain-strict' => ['contain' => 'strict'],
        ]);
        $u('contain', [
            '.contain-size' => ['--tw-contain-size' => 'size', 'contain' => $containValue],
            '.contain-inline-size' => ['--tw-contain-size' => 'inline-size', 'contain' => $containValue],
            '.contain-layout' => ['--tw-contain-layout' => 'layout', 'contain' => $containValue],
            '.contain-paint' => ['--tw-contain-paint' => 'paint', 'contain' => $containValue],
            '.contain-style' => ['--tw-contain-style' => 'style', 'contain' => $containValue],
        ], ['defaults' => 'contain']);
        $mu('content', ['content' => static fn($v) => ['--tw-content' => $v, 'content' => 'var(--tw-content)']], ['values' => $th('content')]);
        $u('forcedColorAdjust', [
            '.forced-color-adjust-auto' => ['forced-color-adjust' => 'auto'],
            '.forced-color-adjust-none' => ['forced-color-adjust' => 'none'],
        ]);
    }
}
