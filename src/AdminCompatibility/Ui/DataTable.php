<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

/**
 * A data table that fills a section card edge to edge (Data grid in a card): a quiet head row, rows 1px apart with
 * an identity cell (thumbnail, name as a quiet link, SKU under it), numbers right-aligned and tabular, a "⋯" row
 * menu that shows on hover or focus, and a footer with the count, rows per page and the pager
 * (templates/ui/table-pager.phtml with js/ui-table-pager.js). See docs/ui-components.md.
 */
class DataTable
{
    /** Scrolls the table sideways on narrow screens; the card keeps its own width. */
    public const SCROLL = 'min-w-0 overflow-x-auto overscroll-x-contain';

    public const TABLE = 'w-full min-w-max border-collapse text-start text-body tabular-nums';

    public const HEAD_CELL = 'h-10 border-b border-line bg-surface px-3 text-start align-middle text-small font-medium'
        . ' whitespace-nowrap text-secondary first:ps-5 last:pe-5';

    /** A body row: a hover tint; a turned-off row (data-off) is toned down. Pair with group/row for ROW_MORE. */
    public const ROW = 'group/row hover:bg-subtle focus-within:bg-subtle data-off:[&>*]:text-muted'
        . ' data-off:[&_img]:opacity-55';

    public const CELL = 'border-b border-line px-3 py-1.5 align-middle first:ps-5 last:pe-5'
        . ' [tr:last-child>&]:border-b-0';

    /** A number column (head and cells): right-aligned, tabular. */
    public const NUM = 'text-end whitespace-nowrap tabular-nums';

    /** The identity cell's content: thumbnail, then the name and the line under it. */
    public const IDENTITY = 'flex min-w-0 items-center gap-3';

    public const THUMB = 'grid size-12 flex-none place-items-center overflow-hidden rounded-tile bg-subtle text-muted';

    /** The record's name as a quiet link to the record: ink at rest, accent and underlined on hover. */
    public const NAME_LINK = 'rounded-[2px] text-body font-medium wrap-anywhere text-ink underline-offset-3'
        . ' decoration-accent/35 hover:text-accent-strong hover:underline focus-visible:outline-2'
        . ' focus-visible:outline-offset-2 focus-visible:outline-focus';

    public const NAME = 'text-body font-medium wrap-anywhere text-ink';

    /** The line under the name (SKU), with room for a badge before it. */
    public const SUB = 'flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-1 text-small text-muted';

    /** The cell holding the row's "⋯" menu (ControlClasses::ROW_MORE). */
    public const MORE_CELL = 'w-px whitespace-nowrap text-end';

    public const FOOT = 'flex min-w-0 flex-wrap items-center gap-x-4 gap-y-2 border-t border-line px-5 py-3 text-small'
        . ' text-secondary';

    /** A small badge on a row's sub line: neutral (Disabled, Out of stock) or info (New). */
    public const BADGE = 'inline-flex h-4.5 flex-none items-center rounded-full bg-surface px-1.5 text-micro'
        . ' font-medium'
        . ' leading-none text-secondary shadow-[inset_0_0_0_1px_var(--color-line)]';

    /** A filled neutral badge (Kept): a row that stays as it is, beside New and Removed ones. */
    public const BADGE_NEUTRAL = 'inline-flex h-4.5 flex-none items-center rounded-full bg-muted-surface px-1.5'
        . ' text-micro'
        . ' font-medium leading-none text-secondary shadow-[inset_0_0_0_1px_var(--color-line)]';

    public const BADGE_INFO = 'inline-flex h-4.5 flex-none items-center rounded-full bg-info-subtle px-1.5 text-micro'
        . ' font-medium leading-none text-info shadow-[inset_0_0_0_1px_var(--color-info-line)]';

    /** A danger badge (Removed): for a row that goes away when the record is saved. */
    public const BADGE_DANGER = 'inline-flex h-4.5 flex-none items-center rounded-full bg-danger-subtle px-1.5'
        . ' text-micro'
        . ' font-medium leading-none text-danger shadow-[inset_0_0_0_1px_var(--color-danger-line)]';
}
