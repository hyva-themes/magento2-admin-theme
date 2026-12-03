<?php

declare(strict_types=1);

namespace Hyva\TwPhp\TailwindPlugins;

use Hyva\TwPhp\Plugin\PluginApi;
use Hyva\TwPhp\Plugin\PluginInterface;
use Hyva\TwPhp\V3\Theme\DefaultTheme;
use Hyva\TwPhp\Util\SvgDataUri;

/**
 * Port of `@tailwindcss/forms` (base reset and `.form-*` classes).
 *
 *   'plugins' => [new \Hyva\TwPhp\TailwindPlugins\Forms()],                       // both strategies
 *   'plugins' => [new \Hyva\TwPhp\TailwindPlugins\Forms(['strategy' => 'class'])], // only `.form-*` classes
 */
final class Forms implements PluginInterface
{
    /** @var array{strategy?:?string} */
    private array $options;

    /** @param array{strategy?:?string} $options `base` or `class` to emit only one of the two */
    public function __construct(array $options = [])
    {
        $this->options = $options;
    }

    public function config(): array
    {
        return [];
    }

    private static function resolveColor(string $color, string $opacityVariable): string
    {
        return str_replace('<alpha-value>', "var($opacityVariable, 1)", $color);
    }

    public function register(PluginApi $api): void
    {
        $colors = DefaultTheme::colors();
        $color = static fn(string $path, string $fallback) => $api->theme($path, $fallback);
        $resolveChevronColor = static function (string $path, string $fallback) use ($api): string {
            $resolved = $api->theme($path);
            if (!is_string($resolved) || $resolved === '' || strpos($resolved, 'var(') !== false) {
                return $fallback;
            }
            return str_replace('<alpha-value>', '1', $resolved);
        };
        $gray500 = $colors['gray'][500];
        $blue600 = $colors['blue'][600];
        // Tailwind's default spacing / border scales (the plugin reads defaultTheme, not the user's theme)
        $s2 = '0.5rem';
        $s3 = '0.75rem';
        $s4 = '1rem';
        $s10 = '2.5rem';
        $borderWidth = '1px';
        $none = '0px';
        $strategy = ($this->options['strategy'] ?? null) === null ? ['base', 'class'] : [(string)$this->options['strategy']];
        $ring = '--tw-ring-inset';
        $forced = ['@media (forced-colors: active) ' => ['appearance' => 'auto']];
        $svgChevron = SvgDataUri::encode('<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 20 20"><path stroke="' . $resolveChevronColor('colors.gray.500', $gray500) . '" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M6 8l4 4 4-4"/></svg>');

        $rules = [
            [
                'base' => ["input:where([type='text'])", 'input:where(:not([type]))', "input:where([type='email'])", "input:where([type='url'])", "input:where([type='password'])", "input:where([type='number'])", "input:where([type='date'])", "input:where([type='datetime-local'])", "input:where([type='month'])", "input:where([type='search'])", "input:where([type='tel'])", "input:where([type='time'])", "input:where([type='week'])", 'select:where([multiple])', 'textarea', 'select'],
                'class' => ['.form-input', '.form-textarea', '.form-select', '.form-multiselect'],
                'styles' => [
                    'appearance' => 'none',
                    'background-color' => '#fff',
                    'border-color' => self::resolveColor($color('colors.gray.500', $gray500), '--tw-border-opacity'),
                    'border-width' => $borderWidth,
                    'border-radius' => $none,
                    'padding-top' => $s2,
                    'padding-right' => $s3,
                    'padding-bottom' => $s2,
                    'padding-left' => $s3,
                    'font-size' => '1rem',
                    'line-height' => '1.5rem',
                    '--tw-shadow' => '0 0 #0000',
                    '&:focus' => [
                        'outline' => '2px solid transparent',
                        'outline-offset' => '2px',
                        $ring => 'var(--tw-empty,/*!*/ /*!*/)',
                        '--tw-ring-offset-width' => '0px',
                        '--tw-ring-offset-color' => '#fff',
                        '--tw-ring-color' => self::resolveColor($color('colors.blue.600', $blue600), '--tw-ring-opacity'),
                        '--tw-ring-offset-shadow' => 'var(--tw-ring-inset) 0 0 0 var(--tw-ring-offset-width) var(--tw-ring-offset-color)',
                        '--tw-ring-shadow' => 'var(--tw-ring-inset) 0 0 0 calc(1px + var(--tw-ring-offset-width)) var(--tw-ring-color)',
                        'box-shadow' => 'var(--tw-ring-offset-shadow), var(--tw-ring-shadow), var(--tw-shadow)',
                        'border-color' => self::resolveColor($color('colors.blue.600', $blue600), '--tw-border-opacity'),
                    ],
                ],
            ],
            [
                'base' => ['input::placeholder', 'textarea::placeholder'],
                'class' => ['.form-input::placeholder', '.form-textarea::placeholder'],
                'styles' => ['color' => self::resolveColor($color('colors.gray.500', $gray500), '--tw-text-opacity'), 'opacity' => '1'],
            ],
            ['base' => ['::-webkit-datetime-edit-fields-wrapper'], 'class' => ['.form-input::-webkit-datetime-edit-fields-wrapper'], 'styles' => ['padding' => '0']],
            ['base' => ['::-webkit-date-and-time-value'], 'class' => ['.form-input::-webkit-date-and-time-value'], 'styles' => ['min-height' => '1.5em']],
            ['base' => ['::-webkit-date-and-time-value'], 'class' => ['.form-input::-webkit-date-and-time-value'], 'styles' => ['text-align' => 'inherit']],
            ['base' => ['::-webkit-datetime-edit'], 'class' => ['.form-input::-webkit-datetime-edit'], 'styles' => ['display' => 'inline-flex']],
            [
                'base' => ['::-webkit-datetime-edit', '::-webkit-datetime-edit-year-field', '::-webkit-datetime-edit-month-field', '::-webkit-datetime-edit-day-field', '::-webkit-datetime-edit-hour-field', '::-webkit-datetime-edit-minute-field', '::-webkit-datetime-edit-second-field', '::-webkit-datetime-edit-millisecond-field', '::-webkit-datetime-edit-meridiem-field'],
                'class' => ['.form-input::-webkit-datetime-edit', '.form-input::-webkit-datetime-edit-year-field', '.form-input::-webkit-datetime-edit-month-field', '.form-input::-webkit-datetime-edit-day-field', '.form-input::-webkit-datetime-edit-hour-field', '.form-input::-webkit-datetime-edit-minute-field', '.form-input::-webkit-datetime-edit-second-field', '.form-input::-webkit-datetime-edit-millisecond-field', '.form-input::-webkit-datetime-edit-meridiem-field'],
                'styles' => ['padding-top' => 0, 'padding-bottom' => 0],
            ],
            [
                'base' => ['select'],
                'class' => ['.form-select'],
                'styles' => [
                    'background-image' => 'url("' . $svgChevron . '")',
                    'background-position' => "right $s2 center",
                    'background-repeat' => 'no-repeat',
                    'background-size' => '1.5em 1.5em',
                    'padding-right' => $s10,
                    'print-color-adjust' => 'exact',
                ],
            ],
            [
                'base' => ['select:where([multiple])', 'select:where([size]:not([size="1"]))'],
                'class' => ['.form-select:where([size]:not([size="1"]))'],
                'styles' => [
                    'background-image' => 'initial',
                    'background-position' => 'initial',
                    'background-repeat' => 'unset',
                    'background-size' => 'initial',
                    'padding-right' => $s3,
                    'print-color-adjust' => 'unset',
                ],
            ],
            [
                'base' => ["input:where([type='checkbox'])", "input:where([type='radio'])"],
                'class' => ['.form-checkbox', '.form-radio'],
                'styles' => [
                    'appearance' => 'none',
                    'padding' => '0',
                    'print-color-adjust' => 'exact',
                    'display' => 'inline-block',
                    'vertical-align' => 'middle',
                    'background-origin' => 'border-box',
                    'user-select' => 'none',
                    'flex-shrink' => '0',
                    'height' => $s4,
                    'width' => $s4,
                    'color' => self::resolveColor($color('colors.blue.600', $blue600), '--tw-text-opacity'),
                    'background-color' => '#fff',
                    'border-color' => self::resolveColor($color('colors.gray.500', $gray500), '--tw-border-opacity'),
                    'border-width' => $borderWidth,
                    '--tw-shadow' => '0 0 #0000',
                ],
            ],
            ['base' => ["input:where([type='checkbox'])"], 'class' => ['.form-checkbox'], 'styles' => ['border-radius' => $none]],
            ['base' => ["input:where([type='radio'])"], 'class' => ['.form-radio'], 'styles' => ['border-radius' => '100%']],
            [
                'base' => ["input:where([type='checkbox']):focus", "input:where([type='radio']):focus"],
                'class' => ['.form-checkbox:focus', '.form-radio:focus'],
                'styles' => [
                    'outline' => '2px solid transparent',
                    'outline-offset' => '2px',
                    $ring => 'var(--tw-empty,/*!*/ /*!*/)',
                    '--tw-ring-offset-width' => '2px',
                    '--tw-ring-offset-color' => '#fff',
                    '--tw-ring-color' => self::resolveColor($color('colors.blue.600', $blue600), '--tw-ring-opacity'),
                    '--tw-ring-offset-shadow' => 'var(--tw-ring-inset) 0 0 0 var(--tw-ring-offset-width) var(--tw-ring-offset-color)',
                    '--tw-ring-shadow' => 'var(--tw-ring-inset) 0 0 0 calc(2px + var(--tw-ring-offset-width)) var(--tw-ring-color)',
                    'box-shadow' => 'var(--tw-ring-offset-shadow), var(--tw-ring-shadow), var(--tw-shadow)',
                ],
            ],
            [
                'base' => ["input:where([type='checkbox']):checked", "input:where([type='radio']):checked"],
                'class' => ['.form-checkbox:checked', '.form-radio:checked'],
                'styles' => ['border-color' => 'transparent', 'background-color' => 'currentColor', 'background-size' => '100% 100%', 'background-position' => 'center', 'background-repeat' => 'no-repeat'],
            ],
            [
                'base' => ["input:where([type='checkbox']):checked"],
                'class' => ['.form-checkbox:checked'],
                'styles' => [
                    'background-image' => 'url("' . SvgDataUri::encode('<svg viewBox="0 0 16 16" fill="white" xmlns="http://www.w3.org/2000/svg"><path d="M12.207 4.793a1 1 0 010 1.414l-5 5a1 1 0 01-1.414 0l-2-2a1 1 0 011.414-1.414L6.5 9.086l4.293-4.293a1 1 0 011.414 0z"/></svg>') . '")',
                ] + $forced,
            ],
            [
                'base' => ["input:where([type='radio']):checked"],
                'class' => ['.form-radio:checked'],
                'styles' => [
                    'background-image' => 'url("' . SvgDataUri::encode('<svg viewBox="0 0 16 16" fill="white" xmlns="http://www.w3.org/2000/svg"><circle cx="8" cy="8" r="3"/></svg>') . '")',
                ] + $forced,
            ],
            [
                'base' => ["input:where([type='checkbox']):checked:hover", "input:where([type='checkbox']):checked:focus", "input:where([type='radio']):checked:hover", "input:where([type='radio']):checked:focus"],
                'class' => ['.form-checkbox:checked:hover', '.form-checkbox:checked:focus', '.form-radio:checked:hover', '.form-radio:checked:focus'],
                'styles' => ['border-color' => 'transparent', 'background-color' => 'currentColor'],
            ],
            [
                'base' => ["input:where([type='checkbox']):indeterminate"],
                'class' => ['.form-checkbox:indeterminate'],
                'styles' => [
                    'background-image' => 'url("' . SvgDataUri::encode('<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 16 16"><path stroke="white" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8h8"/></svg>') . '")',
                    'border-color' => 'transparent',
                    'background-color' => 'currentColor',
                    'background-size' => '100% 100%',
                    'background-position' => 'center',
                    'background-repeat' => 'no-repeat',
                ] + $forced,
            ],
            [
                'base' => ["input:where([type='checkbox']):indeterminate:hover", "input:where([type='checkbox']):indeterminate:focus"],
                'class' => ['.form-checkbox:indeterminate:hover', '.form-checkbox:indeterminate:focus'],
                'styles' => ['border-color' => 'transparent', 'background-color' => 'currentColor'],
            ],
            [
                'base' => ["input:where([type='file'])"],
                'class' => null,
                'styles' => ['background' => 'unset', 'border-color' => 'inherit', 'border-width' => '0', 'border-radius' => '0', 'padding' => '0', 'font-size' => 'unset', 'line-height' => 'inherit'],
            ],
            [
                'base' => ["input:where([type='file']):focus"],
                'class' => null,
                'styles' => ['outline' => ['1px solid ButtonText', '1px auto -webkit-focus-ring-color']],
            ],
        ];

        $forStrategy = static function (string $s) use ($rules): array {
            $out = [];
            foreach ($rules as $rule) {
                if ($rule[$s] === null) {
                    continue;
                }
                $out[] = [implode(',', $rule[$s]) => $rule['styles']];
            }
            return $out;
        };
        if (in_array('base', $strategy, true)) {
            foreach ($forStrategy('base') as $css) {
                $api->addBase($css);
            }
        }
        if (in_array('class', $strategy, true)) {
            $api->addComponents($forStrategy('class'));
        }
    }
}
