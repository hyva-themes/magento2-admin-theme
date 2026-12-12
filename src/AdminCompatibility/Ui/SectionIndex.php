<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

/**
 * "On this page" beside a record page: one entry per section frame, in page order; the current section (an entry with
 * aria-current="location") shows its cards under it. An entry with unsaved changes shows a dot, one with an error turns
 * red (data-error). See docs/ui-components.md.
 */
class SectionIndex
{
    public const ROOT = 'grid min-w-0 content-start gap-0.5';

    public const HEAD = 'mb-1 flex min-h-6 min-w-0 items-center justify-between gap-2 ps-3';

    public const TITLE = 'm-0 text-caption font-medium text-muted';

    /** The extra-small search button in the head (from 12 entries). */
    public const SEARCH_BUTTON = 'inline-grid size-6 flex-none cursor-pointer place-items-center rounded-tile border-0'
        . ' bg-transparent text-muted hover:bg-control-hover hover:text-ink focus-visible:outline-2'
        . ' focus-visible:outline-focus aria-expanded:bg-control-hover aria-expanded:text-ink';

    public const LIST = 'grid min-w-0 gap-0.5';

    /** A section entry. Holds an optional DOT. */
    public const ITEM = 'group/index-item relative flex min-h-7 min-w-0 items-center gap-1.5 rounded-tile px-3 py-1'
        . ' text-small text-secondary no-underline wrap-anywhere hover:bg-control-hover hover:text-ink'
        . ' hover:no-underline'
        . ' focus-visible:outline-2 focus-visible:outline-focus'
        . ' aria-[current=location]:font-medium aria-[current=location]:text-accent-strong'
        . ' before:absolute before:inset-y-1.5 before:start-0 before:hidden before:w-0.5 before:rounded-full'
        . ' before:bg-accent before:content-[\'\'] aria-[current=location]:before:block'
        . ' data-error:text-danger data-error:before:bg-danger';

    /** The cards of the current section, under its entry. */
    public const SUB_LIST = 'grid min-w-0 gap-0.5 pb-1';

    public const SUB_ITEM = 'group/index-item flex min-h-6 min-w-0 items-center gap-1.5 rounded-tile py-0.5 ps-6 pe-3'
        . ' text-caption text-muted no-underline wrap-anywhere hover:bg-control-hover hover:text-ink hover:no-underline'
        . ' focus-visible:outline-2 focus-visible:outline-focus data-on:text-ink data-error:text-danger';

    /** Unsaved changes in the entry's section: shown while the entry has data-dirty. */
    public const DOT = 'ms-auto hidden size-1.5 flex-none rounded-full bg-warning group-data-dirty/index-item:block';
}
