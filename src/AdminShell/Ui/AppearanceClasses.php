<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Ui;

/**
 * Class lists for the parts of an Appearance tab, so sections a module adds look like the built-in ones.
 */
class AppearanceClasses
{
    public const SECTION = 'grid min-w-0 content-start gap-3';
    public const SECTION_HEAD = 'flex min-h-7.5 items-center justify-between gap-3 px-3';
    public const TITLE = 'm-0 flex items-center text-body font-semibold text-ink';
    // The current value beside a title (the palette's name), after a hairline.
    public const TITLE_VALUE = 'ms-2 border-s border-line ps-2 font-normal text-secondary empty:hidden';
    public const HINT = '-mt-2 m-0 px-3 text-small text-secondary';

    // Option cards: a sketch and a label; the checked one is tinted and ringed in the accent.
    public const OPTIONS = 'grid min-w-0 grid-cols-[repeat(auto-fit,minmax(min(100%,8.75rem),1fr))] gap-3';
    public const OPTIONS_3 = 'grid min-w-0 grid-cols-3 gap-3 max-sm:grid-cols-1';
    public const OPTION = 'group/option relative grid min-w-0 cursor-pointer content-start gap-2 rounded-panel bg-subtle p-2'
        . ' text-ink outline-2 -outline-offset-2 outline-transparent transition-[background-color,outline-color]'
        . ' duration-(--duration-fast) hover:bg-accent-subtle has-checked:bg-accent-subtle has-checked:outline-accent'
        . ' has-focus-visible:outline-focus has-focus-visible:outline-offset-2 has-disabled:cursor-not-allowed'
        . ' has-disabled:opacity-55 has-disabled:hover:bg-subtle';
    public const OPTION_LABEL = 'flex min-w-0 flex-wrap items-center gap-x-1.5 px-1 pt-2 pb-1 text-body font-medium'
        . ' group-has-checked/option:text-accent-strong';
    // A card with words only (no sketch).
    public const OPTION_TEXT = 'grid min-w-0 gap-0.5 p-3 text-body font-medium group-has-checked/option:text-accent-strong';
    public const OPTION_HELP = 'basis-full text-caption font-normal text-hint';
    public const OPTION_BADGE = 'ms-auto text-caption font-normal text-hint';

    // Rows: a label and its help with the control at the end (a switch, a field).
    public const ROWS = 'grid min-w-0 gap-2';
    public const ROW = 'flex min-w-0 cursor-pointer items-center gap-3 rounded-panel bg-subtle p-3 text-ink'
        . ' transition-[background-color,box-shadow] duration-(--duration-fast) hover:bg-accent-subtle'
        . ' hover:shadow-[inset_0_0_0_1px_var(--color-accent-muted)] has-disabled:cursor-not-allowed'
        . ' has-disabled:opacity-55 has-disabled:hover:bg-subtle has-disabled:hover:shadow-none';
    /** A colour setting: its name and help over a colour field (AdminCompatibility's ui-colour-field.js). */
    public const COLOUR_ROW = 'grid min-w-0 content-start gap-2.5 rounded-panel bg-subtle p-3 text-ink';
    public const ROW_TEXT = 'grid min-w-0 flex-1 gap-0.5';
    public const ROW_LABEL = 'text-body font-medium text-ink';
    public const ROW_HELP = 'text-small text-hint';
}
