<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

use Hyva\AdminShell\Ui\ControlClasses as Classes;
use Hyva\AdminShell\Ui\Styles;

class PickerConfig
{
    /** Choice chips (design system Chips): 2–5 short options in a row, 6px apart; they wrap when narrow. */
    public const CHIPS = 'flex min-w-0 flex-wrap items-center gap-1.5';

    /** One chip: a small control's height, a hairline that turns accent with a tint when chosen or switched on. */
    public const CHIP = 'inline-flex h-(--size-control-sm) cursor-pointer items-center gap-1.5 rounded-control-sm'
        . ' bg-surface px-3 text-small leading-none font-medium text-ink'
        . ' shadow-[inset_0_0_0_1px_var(--color-line-strong)] transition-shadow'
        . ' enabled:hover:shadow-[inset_0_0_0_1px_var(--color-line-hover)] focus-visible:outline-2'
        . ' focus-visible:outline-offset-2 disabled:cursor-not-allowed disabled:opacity-60'
        . ' aria-checked:bg-accent-subtle aria-checked:text-accent-strong aria-checked:shadow-[inset_0_0_0_1px_var(--color-accent)]'
        . ' aria-pressed:bg-accent-subtle aria-pressed:text-accent-strong'
        . ' aria-pressed:shadow-[inset_0_0_0_1px_var(--color-accent)]';

    /** A value token in a Multi-select's field: filled, on one line. */
    public const TOKEN = 'inline-block h-6 max-w-40 flex-none truncate rounded-sm bg-muted-surface px-2'
        . ' text-small leading-6 font-medium text-ink';

    /** The "+n" token for the chosen values that do not fit. */
    public const TOKEN_MORE = 'inline-flex h-6 flex-none items-center rounded-sm bg-accent-subtle px-2 text-small'
        . ' font-medium text-accent-strong tabular-nums';

    /** All or Chosen above a Multi-select's list. */
    public const SEGMENTS = 'grid grid-cols-2 gap-0.5 rounded-control bg-muted-surface p-0.5';

    public const SEGMENT = 'h-7 cursor-pointer rounded-control-sm px-3 text-small font-medium text-secondary'
        . ' hover:text-ink focus-visible:outline-2 focus-visible:-outline-offset-2 aria-checked:bg-surface'
        . ' aria-checked:text-ink aria-checked:shadow-[inset_0_0_0_1px_var(--color-line)]';

    // phpcs:ignore Magento2.Functions.StaticFunction -- Preserve the helper API used by compatibility templates and adapters.
    public static function labels(): array
    {
        return [
            'search' => (string) __('Search options'),
            'empty' => (string) __('No matching options.'),
            'close' => (string) __('Close'),
            'done' => (string) __('Done'),
            'choose' => (string) __('Choose an option'),
            'none' => (string) __('None selected'),
            'makeDefault' => (string) __('Make default'),
            'isDefault' => (string) __('Default: shown first'),
            'count' => (string) __('%1 of %2'),
            'show' => (string) __('Show'),
            'all' => (string) __('All'),
            'chosen' => (string) __('Chosen'),
            'selectAll' => (string) __('Select all'),
            'selectMatches' => (string) __('Select all %1 matches'),
            'clear' => (string) __('Clear'),
        ];
    }

    /**
     * The picker's classes. Pass the Styles view model so a theme's layout overrides apply; without it they are the
     * defaults, as before, for a module that calls it without one.
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Preserve the helper API used by compatibility templates and adapters.
    public static function classes(?Styles $styles = null): array
    {
        $get = static fn (string $name, string $default): string => $styles?->get($name) ?? $default;
        $button = static fn (string $size, string $variant, bool $icon = false): string
            => $styles?->button($size, $variant, $icon) ?? Classes::button($size, $variant, $icon);

        return [
            'quiet' => $get('control.quiet-button', Classes::QUIET_BUTTON),
            'icon' => $button('small', 'quiet', true),
            'primary' => $get('control.primary-button', Classes::PRIMARY_BUTTON),
            'input' => $get('control.input', Classes::INPUT),
            'inline' => $get('control.inline-input', Classes::INLINE_INPUT),
            'help' => $get('control.help', Classes::HELP),
            'error' => $get('control.help-error', Classes::HELP_ERROR),
            'switch' => $get('control.switch', Classes::SWITCH),
            'small' => $button('small', 'quiet'),
            'chips' => $get('picker.chips', self::CHIPS),
            'chip' => $get('picker.chip', self::CHIP),
            'token' => $get('picker.token', self::TOKEN),
            'tokenMore' => $get('picker.token-more', self::TOKEN_MORE),
            'segments' => $get('picker.segments', self::SEGMENTS),
            'segment' => $get('picker.segment', self::SEGMENT),
        ];
    }

    // phpcs:ignore Magento2.Functions.StaticFunction -- Preserve the helper API used by compatibility templates and adapters.
    public static function optionGroups(array $options, string $parent = '', bool $disabled = false): array
    {
        $groups = [];
        foreach ($options as $key => $option) {
            if (!is_array($option)) {
                $option = ['value' => $key, 'label' => $option];
            }
            $option['disabled'] = $disabled || !empty($option['disabled']) || !empty($option['attributes']['disabled']);
            if (is_array($option['value'] ?? null)) {
                $label = trim((string) ($option['label'] ?? ''));
                $heading = $parent === '' ? $label : $parent . ' › ' . $label;
                foreach (self::optionGroups($option['value'], $heading, $option['disabled']) as $group => $children) {
                    $groups[$group] = [...($groups[$group] ?? []), ...$children];
                }
            } else {
                $groups[$parent][] = $option;
            }
        }

        return $groups;
    }
}
