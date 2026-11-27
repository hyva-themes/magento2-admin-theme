<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Ui;

class ControlClasses
{
    private const BUTTON_FRAME = 'ha-button inline-flex cursor-pointer items-center justify-center'
        . ' gap-2 rounded-control border font-semibold'
        . ' disabled:cursor-not-allowed disabled:opacity-65 aria-disabled:cursor-not-allowed aria-disabled:opacity-65';

    private const BUTTON_SIZE = 'min-h-(--size-control) py-1.5 text-[.8125rem]/[1.3]';
    private const BUTTON_BASE = self::BUTTON_FRAME . ' ' . self::BUTTON_SIZE . ' px-3.5';
    private const SECONDARY = 'border-line-strong bg-surface text-ink shadow-control ha-accent-hover hover:border-line-hover';
    private const QUIET = 'ha-button-quiet border-transparent bg-transparent text-ink ha-accent-hover';
    // A quiet action with words reads as a link: accent text, underlined, nothing behind it until hover.
    private const LINK = 'ha-button-link border-transparent bg-transparent text-accent underline underline-offset-3'
        . ' decoration-accent/35 hover:text-accent-strong hover:decoration-current';
    private const PRIMARY = 'ha-button-primary border-action bg-action text-accent-ink ha-accent-fill';
    // Direction E secondary: a soft accent tint without a border, for page-level actions next to the primary.
    private const TINTED = 'ha-button-tinted border-transparent bg-accent-subtle text-accent-strong hover:bg-accent-muted';

    private const SIZES = [
        'small' => ['min-h-7 text-xs', 'px-2.5 py-1', 'w-7'],
        'default' => [self::BUTTON_SIZE, 'px-3.5', 'w-(--size-control)'],
        'large' => ['min-h-11 text-sm', 'px-4 py-2', 'w-11'],
        'xl' => ['min-h-13 text-base', 'px-5 py-2.5', 'w-13'],
    ];

    private const INPUT_BASE = 'ha-input min-w-0 rounded-control border border-line-strong bg-surface px-3 py-1.5'
        . ' leading-normal text-ink shadow-control placeholder:text-hint hover:border-line-hover'
        . ' focus-visible:border-focus focus-visible:shadow-[0_0_0_1px_var(--color-focus)] focus-visible:outline-none'
        . ' [&[readonly]]:bg-subtle [&[readonly]]:shadow-none aria-invalid:border-danger'
        . ' disabled:cursor-not-allowed disabled:opacity-65';

    public const BUTTON = self::BUTTON_BASE . ' ' . self::SECONDARY;
    public const QUIET_BUTTON = self::BUTTON_FRAME . ' ' . self::BUTTON_SIZE . ' px-1.5 ' . self::LINK;
    // Entries in menus and lists of sections: plain until hovered, like menu items.
    public const MENU_ITEM = self::BUTTON_BASE . ' ' . self::QUIET;
    public const PRIMARY_BUTTON = self::BUTTON_BASE . ' ' . self::PRIMARY;
    public const ICON_BUTTON = self::BUTTON_FRAME . ' ' . self::BUTTON_SIZE . ' ' . self::QUIET . ' w-(--size-control) flex-none px-0';
    public const INPUT = self::INPUT_BASE . ' min-h-(--size-control) w-full';
    public const INLINE_INPUT = self::INPUT_BASE . ' ha-input-inline min-h-(--size-control) w-auto max-w-full';
    public const TEXTAREA = self::INPUT_BASE . ' min-h-24 w-full resize-y';
    public const MULTISELECT = self::INPUT_BASE . ' min-h-24 w-full';
    public const COLOR_INPUT = 'ha-input h-8 w-9.5 flex-none cursor-pointer rounded-control border border-line-strong bg-surface p-0.75';
    public const CHECK = 'ha-check mt-[.2125em] size-4 flex-none accent-action disabled:cursor-not-allowed disabled:opacity-65';
    public const CHOICE = 'ha-choice inline-flex min-h-7 cursor-pointer items-start gap-2';
    public const HELP = 'ha-help text-[.8125rem] text-muted';
    public const HELP_ERROR = 'ha-help ha-help-error text-[.8125rem] text-danger';
    public const LABEL = 'ha-label text-[.8125rem] font-medium text-ink';
    public const FIELD = 'ha-field grid min-w-0 gap-1.5';
    public const FIELD_GROUP = 'grid min-w-0 grid-cols-1 items-start gap-5';
    public const FIELDSET = 'ha-fieldset grid min-w-0 gap-3 [&>legend]:font-semibold [&>legend]:text-ink';
    public const PANEL = 'ha-panel min-w-0 rounded-panel border border-line bg-surface p-[clamp(1rem,2.5vw,1.25rem)] text-ink shadow-panel';

    // phpcs:ignore Magento2.Functions.StaticFunction -- Preserve the class helper API shared by Admin Shell and compatibility templates.
    public static function button(string $size = 'default', string $variant = 'secondary', bool $icon = false): string
    {
        [$base, $padding, $width] = self::SIZES[$size] ?? self::SIZES['default'];
        $style = match ($variant) {
            'primary' => self::PRIMARY,
            'quiet' => $icon ? self::QUIET : self::LINK,
            'menu' => self::QUIET,
            'tinted' => self::TINTED,
            default => self::SECONDARY,
        };
        $touch = $size === 'small' ? ' pointer-coarse:min-h-11' : '';

        $padding = $variant === 'quiet' && !$icon ? 'px-1.5 py-1' : $padding;

        return self::BUTTON_FRAME . ' ' . $base . ' ' . $style . $touch
            . ($icon ? ' ' . $width . ' flex-none px-0' . ($touch ? ' pointer-coarse:min-w-11' : '') : ' ' . $padding);
    }
}
