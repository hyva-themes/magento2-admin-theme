<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Theme;

use Closure;
use Hyva\TwPhp\Util\Str;

/** Tailwind CSS v3.4 default theme. */
final class DefaultTheme
{
    private const PALETTE = [
        'slate' => 'f8fafc f1f5f9 e2e8f0 cbd5e1 94a3b8 64748b 475569 334155 1e293b 0f172a 020617',
        'gray' => 'f9fafb f3f4f6 e5e7eb d1d5db 9ca3af 6b7280 4b5563 374151 1f2937 111827 030712',
        'zinc' => 'fafafa f4f4f5 e4e4e7 d4d4d8 a1a1aa 71717a 52525b 3f3f46 27272a 18181b 09090b',
        'neutral' => 'fafafa f5f5f5 e5e5e5 d4d4d4 a3a3a3 737373 525252 404040 262626 171717 0a0a0a',
        'stone' => 'fafaf9 f5f5f4 e7e5e4 d6d3d1 a8a29e 78716c 57534e 44403c 292524 1c1917 0c0a09',
        'red' => 'fef2f2 fee2e2 fecaca fca5a5 f87171 ef4444 dc2626 b91c1c 991b1b 7f1d1d 450a0a',
        'orange' => 'fff7ed ffedd5 fed7aa fdba74 fb923c f97316 ea580c c2410c 9a3412 7c2d12 431407',
        'amber' => 'fffbeb fef3c7 fde68a fcd34d fbbf24 f59e0b d97706 b45309 92400e 78350f 451a03',
        'yellow' => 'fefce8 fef9c3 fef08a fde047 facc15 eab308 ca8a04 a16207 854d0e 713f12 422006',
        'lime' => 'f7fee7 ecfccb d9f99d bef264 a3e635 84cc16 65a30d 4d7c0f 3f6212 365314 1a2e05',
        'green' => 'f0fdf4 dcfce7 bbf7d0 86efac 4ade80 22c55e 16a34a 15803d 166534 14532d 052e16',
        'emerald' => 'ecfdf5 d1fae5 a7f3d0 6ee7b7 34d399 10b981 059669 047857 065f46 064e3b 022c22',
        'teal' => 'f0fdfa ccfbf1 99f6e4 5eead4 2dd4bf 14b8a6 0d9488 0f766e 115e59 134e4a 042f2e',
        'cyan' => 'ecfeff cffafe a5f3fc 67e8f9 22d3ee 06b6d4 0891b2 0e7490 155e75 164e63 083344',
        'sky' => 'f0f9ff e0f2fe bae6fd 7dd3fc 38bdf8 0ea5e9 0284c7 0369a1 075985 0c4a6e 082f49',
        'blue' => 'eff6ff dbeafe bfdbfe 93c5fd 60a5fa 3b82f6 2563eb 1d4ed8 1e40af 1e3a8a 172554',
        'indigo' => 'eef2ff e0e7ff c7d2fe a5b4fc 818cf8 6366f1 4f46e5 4338ca 3730a3 312e81 1e1b4b',
        'violet' => 'f5f3ff ede9fe ddd6fe c4b5fd a78bfa 8b5cf6 7c3aed 6d28d9 5b21b6 4c1d95 2e1065',
        'purple' => 'faf5ff f3e8ff e9d5ff d8b4fe c084fc a855f7 9333ea 7e22ce 6b21a8 581c87 3b0764',
        'fuchsia' => 'fdf4ff fae8ff f5d0fe f0abfc e879f9 d946ef c026d3 a21caf 86198f 701a75 4a044e',
        'pink' => 'fdf2f8 fce7f3 fbcfe8 f9a8d4 f472b6 ec4899 db2777 be185d 9d174d 831843 500724',
        'rose' => 'fff1f2 ffe4e6 fecdd3 fda4af fb7185 f43f5e e11d48 be123c 9f1239 881337 4c0519',
    ];

    private const SHADES = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];

    public static function colors(): array
    {
        $c = [
            'inherit' => 'inherit',
            'current' => 'currentColor',
            'transparent' => 'transparent',
            'black' => '#000',
            'white' => '#fff',
        ];
        foreach (self::PALETTE as $name => $hexes) {
            $c[$name] = [];
            foreach (explode(' ', $hexes) as $i => $hex) {
                $c[$name][self::SHADES[$i]] = '#' . $hex;
            }
        }
        return $c;
    }

    /** @param list<int> $denominators */
    private static function fractions(array $denominators): array
    {
        $out = [];
        foreach ($denominators as $d) {
            for ($n = 1; $n < $d; $n++) {
                $out["$n/$d"] = Str::num($n / $d * 100) . '%';
            }
        }
        return $out;
    }

    private static function px(array $nums): array
    {
        $o = [];
        foreach ($nums as $n) {
            $o[(string)$n] = $n . 'px';
        }
        return $o;
    }

    private static function deg(array $nums): array
    {
        $o = [];
        foreach ($nums as $n) {
            $o[(string)$n] = $n . 'deg';
        }
        return $o;
    }

    /** @return array<string,string> */
    private static function scale(array $map): array
    {
        $o = [];
        foreach ($map as $k => $v) {
            $o[(string)$k] = (string)$v;
        }
        return $o;
    }

    public static function spacing(): array
    {
        $s = ['px' => '1px', '0' => '0px'];
        foreach ([0.5, 1, 1.5, 2, 2.5, 3, 3.5] as $n) {
            $s[Str::num($n)] = Str::num($n / 4) . 'rem';
        }
        foreach ([4, 5, 6, 7, 8, 9, 10, 11, 12, 14, 16, 20, 24, 28, 32, 36, 40, 44, 48, 52, 56, 60, 64, 72, 80, 96] as $n) {
            $s[(string)$n] = Str::num($n / 4) . 'rem';
        }
        return $s;
    }

    private static function opacity(): array
    {
        $o = [];
        for ($i = 0; $i <= 100; $i += 5) {
            $o[(string)$i] = Str::num($i / 100);
        }
        return $o;
    }

    private static function gridLines(int $max): array
    {
        $o = ['auto' => 'auto'];
        for ($i = 1; $i <= $max; $i++) {
            $o[(string)$i] = (string)$i;
        }
        return $o;
    }

    private static function gridSpan(int $max): array
    {
        $o = ['auto' => 'auto'];
        for ($i = 1; $i <= $max; $i++) {
            $o["span-$i"] = "span $i / span $i";
        }
        $o['span-full'] = '1 / -1';
        return $o;
    }

    private static function gridTemplate(int $max): array
    {
        $o = ['none' => 'none', 'subgrid' => 'subgrid'];
        for ($i = 1; $i <= $max; $i++) {
            $o[(string)$i] = "repeat($i, minmax(0, 1fr))";
        }
        return $o;
    }

    /** @return array<string,mixed> */
    public static function get(): array
    {
        $full = ['full' => '100%'];
        $sizing = ['min' => 'min-content', 'max' => 'max-content', 'fit' => 'fit-content'];
        $viewportW = ['screen' => '100vw', 'svw' => '100svw', 'lvw' => '100lvw', 'dvw' => '100dvw'];
        $viewportH = ['screen' => '100vh', 'svh' => '100svh', 'lvh' => '100lvh', 'dvh' => '100dvh'];
        $colors = static fn(Closure $theme) => $theme('colors');
        $spacing = static fn(Closure $theme) => $theme('spacing');

        return [
            'accentColor' => static fn(Closure $theme) => ['auto' => 'auto'] + $theme('colors'),
            'animation' => [
                'none' => 'none',
                'spin' => 'spin 1s linear infinite',
                'ping' => 'ping 1s cubic-bezier(0, 0, 0.2, 1) infinite',
                'pulse' => 'pulse 2s cubic-bezier(0.4, 0, 0.6, 1) infinite',
                'bounce' => 'bounce 1s infinite',
            ],
            'aria' => [
                'busy' => 'busy="true"', 'checked' => 'checked="true"', 'disabled' => 'disabled="true"',
                'expanded' => 'expanded="true"', 'hidden' => 'hidden="true"', 'pressed' => 'pressed="true"',
                'readonly' => 'readonly="true"', 'required' => 'required="true"', 'selected' => 'selected="true"',
            ],
            'aspectRatio' => ['auto' => 'auto', 'square' => '1 / 1', 'video' => '16 / 9'],
            'backdropBlur' => static fn(Closure $theme) => $theme('blur'),
            'backdropBrightness' => static fn(Closure $theme) => $theme('brightness'),
            'backdropContrast' => static fn(Closure $theme) => $theme('contrast'),
            'backdropGrayscale' => static fn(Closure $theme) => $theme('grayscale'),
            'backdropHueRotate' => static fn(Closure $theme) => $theme('hueRotate'),
            'backdropInvert' => static fn(Closure $theme) => $theme('invert'),
            'backdropOpacity' => static fn(Closure $theme) => $theme('opacity'),
            'backdropSaturate' => static fn(Closure $theme) => $theme('saturate'),
            'backdropSepia' => static fn(Closure $theme) => $theme('sepia'),
            'backgroundColor' => $colors,
            'backgroundImage' => [
                'none' => 'none',
                'gradient-to-t' => 'linear-gradient(to top, var(--tw-gradient-stops))',
                'gradient-to-tr' => 'linear-gradient(to top right, var(--tw-gradient-stops))',
                'gradient-to-r' => 'linear-gradient(to right, var(--tw-gradient-stops))',
                'gradient-to-br' => 'linear-gradient(to bottom right, var(--tw-gradient-stops))',
                'gradient-to-b' => 'linear-gradient(to bottom, var(--tw-gradient-stops))',
                'gradient-to-bl' => 'linear-gradient(to bottom left, var(--tw-gradient-stops))',
                'gradient-to-l' => 'linear-gradient(to left, var(--tw-gradient-stops))',
                'gradient-to-tl' => 'linear-gradient(to top left, var(--tw-gradient-stops))',
            ],
            'backgroundOpacity' => static fn(Closure $theme) => $theme('opacity'),
            'backgroundPosition' => [
                'bottom' => 'bottom', 'center' => 'center', 'left' => 'left', 'left-bottom' => 'left bottom',
                'left-top' => 'left top', 'right' => 'right', 'right-bottom' => 'right bottom',
                'right-top' => 'right top', 'top' => 'top',
            ],
            'backgroundSize' => ['auto' => 'auto', 'cover' => 'cover', 'contain' => 'contain'],
            'blur' => [
                '0' => '0', 'none' => '', 'sm' => '4px', 'DEFAULT' => '8px', 'md' => '12px', 'lg' => '16px',
                'xl' => '24px', '2xl' => '40px', '3xl' => '64px',
            ],
            'borderColor' => static fn(Closure $theme) => $theme('colors') + ['DEFAULT' => $theme('colors.gray.200', 'currentColor')],
            'borderOpacity' => static fn(Closure $theme) => $theme('opacity'),
            'borderRadius' => [
                'none' => '0px', 'sm' => '0.125rem', 'DEFAULT' => '0.25rem', 'md' => '0.375rem', 'lg' => '0.5rem',
                'xl' => '0.75rem', '2xl' => '1rem', '3xl' => '1.5rem', 'full' => '9999px',
            ],
            'borderSpacing' => $spacing,
            'borderWidth' => ['DEFAULT' => '1px'] + self::px([0, 2, 4, 8]),
            'boxShadow' => [
                'sm' => '0 1px 2px 0 rgb(0 0 0 / 0.05)',
                'DEFAULT' => '0 1px 3px 0 rgb(0 0 0 / 0.1), 0 1px 2px -1px rgb(0 0 0 / 0.1)',
                'md' => '0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1)',
                'lg' => '0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1)',
                'xl' => '0 20px 25px -5px rgb(0 0 0 / 0.1), 0 8px 10px -6px rgb(0 0 0 / 0.1)',
                '2xl' => '0 25px 50px -12px rgb(0 0 0 / 0.25)',
                'inner' => 'inset 0 2px 4px 0 rgb(0 0 0 / 0.05)',
                'none' => 'none',
            ],
            'boxShadowColor' => $colors,
            'brightness' => self::scale([0 => '0', 50 => '.5', 75 => '.75', 90 => '.9', 95 => '.95', 100 => '1', 105 => '1.05', 110 => '1.1', 125 => '1.25', 150 => '1.5', 200 => '2']),
            'caretColor' => $colors,
            'colors' => self::colors(),
            'columns' => [
                'auto' => 'auto', '1' => '1', '2' => '2', '3' => '3', '4' => '4', '5' => '5', '6' => '6', '7' => '7',
                '8' => '8', '9' => '9', '10' => '10', '11' => '11', '12' => '12',
                '3xs' => '16rem', '2xs' => '18rem', 'xs' => '20rem', 'sm' => '24rem', 'md' => '28rem', 'lg' => '32rem',
                'xl' => '36rem', '2xl' => '42rem', '3xl' => '48rem', '4xl' => '56rem', '5xl' => '64rem',
                '6xl' => '72rem', '7xl' => '80rem',
            ],
            'container' => [],
            'content' => ['none' => 'none'],
            'contrast' => self::scale([0 => '0', 50 => '.5', 75 => '.75', 100 => '1', 125 => '1.25', 150 => '1.5', 200 => '2']),
            'cursor' => array_combine($c = [
                'auto', 'default', 'pointer', 'wait', 'text', 'move', 'help', 'not-allowed', 'none', 'context-menu',
                'progress', 'cell', 'crosshair', 'vertical-text', 'alias', 'copy', 'no-drop', 'grab', 'grabbing',
                'all-scroll', 'col-resize', 'row-resize', 'n-resize', 'e-resize', 's-resize', 'w-resize', 'ne-resize',
                'nw-resize', 'se-resize', 'sw-resize', 'ew-resize', 'ns-resize', 'nesw-resize', 'nwse-resize',
                'zoom-in', 'zoom-out',
            ], $c),
            'data' => [],
            'divideColor' => static fn(Closure $theme) => $theme('borderColor'),
            'divideOpacity' => static fn(Closure $theme) => $theme('borderOpacity'),
            'divideWidth' => static fn(Closure $theme) => $theme('borderWidth'),
            'dropShadow' => [
                'sm' => '0 1px 1px rgb(0 0 0 / 0.05)',
                'DEFAULT' => ['0 1px 2px rgb(0 0 0 / 0.1)', '0 1px 1px rgb(0 0 0 / 0.06)'],
                'md' => ['0 4px 3px rgb(0 0 0 / 0.07)', '0 2px 2px rgb(0 0 0 / 0.06)'],
                'lg' => ['0 10px 8px rgb(0 0 0 / 0.04)', '0 4px 3px rgb(0 0 0 / 0.1)'],
                'xl' => ['0 20px 13px rgb(0 0 0 / 0.03)', '0 8px 5px rgb(0 0 0 / 0.08)'],
                '2xl' => '0 25px 25px rgb(0 0 0 / 0.15)',
                'none' => '0 0 #0000',
            ],
            'fill' => static fn(Closure $theme) => ['none' => 'none'] + $theme('colors'),
            'flex' => ['1' => '1 1 0%', 'auto' => '1 1 auto', 'initial' => '0 1 auto', 'none' => 'none'],
            'flexBasis' => static fn(Closure $theme) => ['auto' => 'auto'] + $theme('spacing') + self::fractions([2, 3, 4, 5, 6, 12]) + $full,
            'flexGrow' => ['0' => '0', 'DEFAULT' => '1'],
            'flexShrink' => ['0' => '0', 'DEFAULT' => '1'],
            'fontFamily' => [
                'sans' => ['ui-sans-serif', 'system-ui', 'sans-serif', '"Apple Color Emoji"', '"Segoe UI Emoji"', '"Segoe UI Symbol"', '"Noto Color Emoji"'],
                'serif' => ['ui-serif', 'Georgia', 'Cambria', '"Times New Roman"', 'Times', 'serif'],
                'mono' => ['ui-monospace', 'SFMono-Regular', 'Menlo', 'Monaco', 'Consolas', '"Liberation Mono"', '"Courier New"', 'monospace'],
            ],
            'fontSize' => [
                'xs' => ['0.75rem', ['lineHeight' => '1rem']],
                'sm' => ['0.875rem', ['lineHeight' => '1.25rem']],
                'base' => ['1rem', ['lineHeight' => '1.5rem']],
                'lg' => ['1.125rem', ['lineHeight' => '1.75rem']],
                'xl' => ['1.25rem', ['lineHeight' => '1.75rem']],
                '2xl' => ['1.5rem', ['lineHeight' => '2rem']],
                '3xl' => ['1.875rem', ['lineHeight' => '2.25rem']],
                '4xl' => ['2.25rem', ['lineHeight' => '2.5rem']],
                '5xl' => ['3rem', ['lineHeight' => '1']],
                '6xl' => ['3.75rem', ['lineHeight' => '1']],
                '7xl' => ['4.5rem', ['lineHeight' => '1']],
                '8xl' => ['6rem', ['lineHeight' => '1']],
                '9xl' => ['8rem', ['lineHeight' => '1']],
            ],
            'fontWeight' => [
                'thin' => '100', 'extralight' => '200', 'light' => '300', 'normal' => '400', 'medium' => '500',
                'semibold' => '600', 'bold' => '700', 'extrabold' => '800', 'black' => '900',
            ],
            'gap' => $spacing,
            'gradientColorStops' => $colors,
            'gradientColorStopPositions' => (static function (): array {
                $o = [];
                for ($i = 0; $i <= 100; $i += 5) {
                    $o["$i%"] = "$i%";
                }
                return $o;
            })(),
            'grayscale' => ['0' => '0', 'DEFAULT' => '100%'],
            'gridAutoColumns' => ['auto' => 'auto', 'min' => 'min-content', 'max' => 'max-content', 'fr' => 'minmax(0, 1fr)'],
            'gridAutoRows' => ['auto' => 'auto', 'min' => 'min-content', 'max' => 'max-content', 'fr' => 'minmax(0, 1fr)'],
            'gridColumn' => self::gridSpan(12),
            'gridColumnEnd' => self::gridLines(13),
            'gridColumnStart' => self::gridLines(13),
            'gridRow' => self::gridSpan(12),
            'gridRowEnd' => self::gridLines(13),
            'gridRowStart' => self::gridLines(13),
            'gridTemplateColumns' => self::gridTemplate(12),
            'gridTemplateRows' => self::gridTemplate(12),
            'height' => static fn(Closure $theme) => ['auto' => 'auto'] + $theme('spacing') + self::fractions([2, 3, 4, 5, 6]) + $full + $viewportH + $sizing,
            'hueRotate' => self::deg([0, 15, 30, 60, 90, 180]),
            'inset' => static fn(Closure $theme) => ['auto' => 'auto'] + $theme('spacing') + self::fractions([2, 3, 4]) + $full,
            'invert' => ['0' => '0', 'DEFAULT' => '100%'],
            'keyframes' => [
                'spin' => ['to' => ['transform' => 'rotate(360deg)']],
                'ping' => ['75%, 100%' => ['transform' => 'scale(2)', 'opacity' => '0']],
                'pulse' => ['50%' => ['opacity' => '.5']],
                'bounce' => [
                    '0%, 100%' => ['transform' => 'translateY(-25%)', 'animationTimingFunction' => 'cubic-bezier(0.8,0,1,1)'],
                    '50%' => ['transform' => 'none', 'animationTimingFunction' => 'cubic-bezier(0,0,0.2,1)'],
                ],
            ],
            'letterSpacing' => [
                'tighter' => '-0.05em', 'tight' => '-0.025em', 'normal' => '0em', 'wide' => '0.025em',
                'wider' => '0.05em', 'widest' => '0.1em',
            ],
            'lineClamp' => ['1' => '1', '2' => '2', '3' => '3', '4' => '4', '5' => '5', '6' => '6'],
            'lineHeight' => [
                'none' => '1', 'tight' => '1.25', 'snug' => '1.375', 'normal' => '1.5', 'relaxed' => '1.625', 'loose' => '2',
                '3' => '.75rem', '4' => '1rem', '5' => '1.25rem', '6' => '1.5rem', '7' => '1.75rem', '8' => '2rem',
                '9' => '2.25rem', '10' => '2.5rem',
            ],
            'listStyleImage' => ['none' => 'none'],
            'listStyleType' => ['none' => 'none', 'disc' => 'disc', 'decimal' => 'decimal'],
            'margin' => static fn(Closure $theme) => ['auto' => 'auto'] + $theme('spacing'),
            'maxHeight' => static fn(Closure $theme) => $theme('spacing') + ['none' => 'none'] + $full + $viewportH + $sizing,
            'maxWidth' => static fn(Closure $theme, array $h) => $theme('spacing') + [
                'none' => 'none', 'xs' => '20rem', 'sm' => '24rem', 'md' => '28rem', 'lg' => '32rem', 'xl' => '36rem',
                '2xl' => '42rem', '3xl' => '48rem', '4xl' => '56rem', '5xl' => '64rem', '6xl' => '72rem', '7xl' => '80rem',
            ] + $full + $sizing + ['prose' => '65ch'] + $h['breakpoints']($theme('screens')),
            'minHeight' => static fn(Closure $theme) => $theme('spacing') + $full + $viewportH + $sizing,
            'minWidth' => static fn(Closure $theme) => $theme('spacing') + $full + $sizing,
            'objectPosition' => [
                'bottom' => 'bottom', 'center' => 'center', 'left' => 'left', 'left-bottom' => 'left bottom',
                'left-top' => 'left top', 'right' => 'right', 'right-bottom' => 'right bottom',
                'right-top' => 'right top', 'top' => 'top',
            ],
            'opacity' => self::opacity(),
            'order' => [
                'first' => '-9999', 'last' => '9999', 'none' => '0', '1' => '1', '2' => '2', '3' => '3', '4' => '4',
                '5' => '5', '6' => '6', '7' => '7', '8' => '8', '9' => '9', '10' => '10', '11' => '11', '12' => '12',
            ],
            'outlineColor' => $colors,
            'outlineOffset' => self::px([0, 1, 2, 4, 8]),
            'outlineWidth' => self::px([0, 1, 2, 4, 8]),
            'padding' => $spacing,
            'placeholderColor' => $colors,
            'placeholderOpacity' => static fn(Closure $theme) => $theme('opacity'),
            'ringColor' => static fn(Closure $theme) => ['DEFAULT' => $theme('colors.blue.500', '#3b82f6')] + $theme('colors'),
            'ringOffsetColor' => $colors,
            'ringOffsetWidth' => self::px([0, 1, 2, 4, 8]),
            'ringOpacity' => static fn(Closure $theme) => ['DEFAULT' => '0.5'] + $theme('opacity'),
            'ringWidth' => ['DEFAULT' => '3px'] + self::px([0, 1, 2, 4, 8]),
            'rotate' => self::deg([0, 1, 2, 3, 6, 12, 45, 90, 180]),
            'saturate' => self::scale([0 => '0', 50 => '.5', 100 => '1', 150 => '1.5', 200 => '2']),
            'scale' => self::scale([0 => '0', 50 => '.5', 75 => '.75', 90 => '.9', 95 => '.95', 100 => '1', 105 => '1.05', 110 => '1.1', 125 => '1.25', 150 => '1.5']),
            'screens' => ['sm' => '640px', 'md' => '768px', 'lg' => '1024px', 'xl' => '1280px', '2xl' => '1536px'],
            'scrollMargin' => $spacing,
            'scrollPadding' => $spacing,
            'sepia' => ['0' => '0', 'DEFAULT' => '100%'],
            'size' => static fn(Closure $theme) => ['auto' => 'auto'] + $theme('spacing') + self::fractions([2, 3, 4, 5, 6, 12]) + $full + $sizing,
            'skew' => self::deg([0, 1, 2, 3, 6, 12]),
            'space' => $spacing,
            'spacing' => self::spacing(),
            'stroke' => static fn(Closure $theme) => ['none' => 'none'] + $theme('colors'),
            'strokeWidth' => ['0' => '0', '1' => '1', '2' => '2'],
            'supports' => [],
            'textColor' => $colors,
            'textDecorationColor' => $colors,
            'textDecorationThickness' => ['auto' => 'auto', 'from-font' => 'from-font'] + self::px([0, 1, 2, 4, 8]),
            'textIndent' => $spacing,
            'textOpacity' => static fn(Closure $theme) => $theme('opacity'),
            'textUnderlineOffset' => ['auto' => 'auto'] + self::px([0, 1, 2, 4, 8]),
            'transformOrigin' => [
                'center' => 'center', 'top' => 'top', 'top-right' => 'top right', 'right' => 'right',
                'bottom-right' => 'bottom right', 'bottom' => 'bottom', 'bottom-left' => 'bottom left',
                'left' => 'left', 'top-left' => 'top left',
            ],
            'transitionDelay' => ['0' => '0s', '75' => '75ms', '100' => '100ms', '150' => '150ms', '200' => '200ms', '300' => '300ms', '500' => '500ms', '700' => '700ms', '1000' => '1000ms'],
            'transitionDuration' => ['DEFAULT' => '150ms', '0' => '0s', '75' => '75ms', '100' => '100ms', '150' => '150ms', '200' => '200ms', '300' => '300ms', '500' => '500ms', '700' => '700ms', '1000' => '1000ms'],
            'transitionProperty' => [
                'none' => 'none',
                'all' => 'all',
                'DEFAULT' => 'color, background-color, border-color, text-decoration-color, fill, stroke, opacity, box-shadow, transform, filter, backdrop-filter',
                'colors' => 'color, background-color, border-color, text-decoration-color, fill, stroke',
                'opacity' => 'opacity',
                'shadow' => 'box-shadow',
                'transform' => 'transform',
            ],
            'transitionTimingFunction' => [
                'DEFAULT' => 'cubic-bezier(0.4, 0, 0.2, 1)', 'linear' => 'linear', 'in' => 'cubic-bezier(0.4, 0, 1, 1)',
                'out' => 'cubic-bezier(0, 0, 0.2, 1)', 'in-out' => 'cubic-bezier(0.4, 0, 0.2, 1)',
            ],
            'translate' => static fn(Closure $theme) => $theme('spacing') + self::fractions([2, 3, 4]) + $full,
            'width' => static fn(Closure $theme) => ['auto' => 'auto'] + $theme('spacing') + self::fractions([2, 3, 4, 5, 6, 12]) + $full + $viewportW + $sizing,
            'willChange' => ['auto' => 'auto', 'scroll' => 'scroll-position', 'contents' => 'contents', 'transform' => 'transform'],
            'zIndex' => ['auto' => 'auto', '0' => '0', '10' => '10', '20' => '20', '30' => '30', '40' => '40', '50' => '50'],
        ];
    }
}
