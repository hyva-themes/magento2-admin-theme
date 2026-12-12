<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

/**
 * Lists of products on a record page and the controls that fill them: the Related list (a few products with a
 * neutral remove), the Add field (find products by name or SKU and add them), Paste a list (SKUs), and the Manage
 * products dialog (templates/ui/manage-products.phtml, js/ui-manage-products.js) with its ordered list.
 * See docs/ui-components.md.
 */
class ProductList
{
    /** A card's title with its count after it ("Related 2"). */
    public const TITLE_ROW = 'flex min-w-0 items-center gap-2';

    public const COUNT = 'inline-grid h-4.5 min-w-4.5 place-items-center rounded-pill bg-control-hover px-1.5 text-micro'
        . ' font-semibold text-secondary tabular-nums';

    /** Related list: one row per product, a 32px thumbnail, the name, and remove at the end. */
    public const RELATED = 'm-0 grid min-w-0 list-none gap-1 p-0';

    public const RELATED_ITEM = 'flex min-h-(--size-control) min-w-0 items-center gap-2.5';

    /** The 32px thumbnail (an image placeholder until the image loads). */
    public const THUMB_SM = 'relative grid size-8 flex-none place-items-center overflow-hidden rounded-tile bg-muted-surface'
        . ' text-muted [&>svg]:size-4';

    /** The 40px thumbnail of a table row. */
    public const THUMB = 'relative grid size-10 flex-none place-items-center overflow-hidden rounded-tile bg-muted-surface'
        . ' text-muted [&>svg]:size-4';

    public const IMAGE = 'absolute inset-0 block size-full object-cover';

    /** A product's name as a quiet link to the product: ink at rest, accent and underlined on hover. */
    public const NAME_LINK = 'min-w-0 truncate rounded-[2px] text-body font-medium text-ink underline-offset-3'
        . ' decoration-accent/35 hover:text-accent-strong hover:underline focus-visible:outline-2'
        . ' focus-visible:outline-offset-2 focus-visible:outline-focus';

    public const NAME = 'min-w-0 truncate text-body font-medium text-ink';

    /** The quiet line under a name: badges, then the SKU. */
    public const SUB = 'flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-1 justify-self-stretch text-small text-muted';

    /** Small badges on the line under a name. */
    public const BADGE = 'inline-flex h-4.5 flex-none items-center rounded-full bg-surface px-1.5 text-micro font-medium'
        . ' leading-none text-secondary shadow-[inset_0_0_0_1px_var(--color-line)]';

    /** Disabled on a bundle or grouped item: filled neutral, as the bundle and grouped designs draw it. */
    public const BADGE_NEUTRAL = 'inline-flex h-4.5 flex-none items-center rounded-full bg-muted-surface px-1.5 text-micro'
        . ' font-medium leading-none text-secondary shadow-[inset_0_0_0_1px_var(--color-line)]';

    public const BADGE_WARNING = 'inline-flex h-4.5 flex-none items-center rounded-full bg-warning-subtle px-1.5 text-micro'
        . ' font-medium leading-none text-warning shadow-[inset_0_0_0_1px_var(--color-warning-line)]';

    /** A remove you can undo: neutral at rest, red on hover. Add ControlClasses::button('small', 'quiet', true). */
    public const REMOVE = 'flex-none text-muted hover:text-danger focus-visible:text-danger';

    /**
     * Row actions on a white plate at the end of a row: shown while the row is hovered or has focus, always on touch
     * screens. The row needs `group/row` and `relative`.
     */
    public const ROW_ACTIONS = 'absolute end-2 top-1/2 z-2 flex -translate-y-1/2 items-center gap-0.5 rounded-control bg-surface'
        . ' p-0.5 opacity-0 shadow-(--shadow-float) group-hover/row:opacity-100 group-focus-within/row:opacity-100'
        . ' pointer-coarse:static pointer-coarse:translate-y-0 pointer-coarse:opacity-100 pointer-coarse:shadow-none'
        . ' motion-safe:transition-opacity motion-safe:duration-(--duration-fast)';

    /**
     * An ordered list of products with columns (grouped products): a head row, then rows with a grip, the product,
     * and the list's own columns. Give the head and each row the same COLUMNS_* grid. Below 36rem of card width the
     * columns wrap under the product and their labels show.
     */
    public const ORDERED = 'm-0 grid min-w-0 list-none border-t border-line p-0';

    public const ORDERED_HEAD = 'hidden h-10 items-center gap-x-3 px-3 text-small font-medium whitespace-nowrap text-secondary'
        . ' @min-[36rem]/card:grid';

    public const ORDERED_ROW = 'group/row relative grid min-h-13 items-center gap-x-3 gap-y-1.5 border-t border-line bg-surface'
        . ' px-3 py-2 first:border-t-0 hover:bg-subtle focus-within:bg-subtle data-off:[&_[data-row-text]]:text-muted'
        . ' data-off:[&_img]:opacity-55 motion-safe:transition-[background-color,opacity] motion-safe:duration-150'
        . ' data-[collection-dragging]:bg-subtle data-[collection-dragging]:opacity-60'
        . ' data-[collection-lifted]:bg-accent-subtle data-[collection-drop=before]:shadow-[inset_0_2px_0_var(--color-accent)]'
        . ' data-[collection-drop=after]:shadow-[inset_0_-2px_0_var(--color-accent)]';

    /** Grip, product, price, default quantity, actions. */
    public const COLUMNS_GROUPED = 'grid-cols-[1.75rem_minmax(0,1fr)]'
        . ' @min-[36rem]/card:grid-cols-[1.75rem_minmax(0,1fr)_7rem_8rem_4.75rem]';

    /** A cell after the product: under it on a narrow card, in its column on a wide one. */
    public const ORDERED_CELL = 'col-start-2 flex min-w-0 items-center gap-2 @min-[36rem]/card:col-start-auto';

    public const ORDERED_NUMBER = 'col-start-2 text-body text-ink tabular-nums @min-[36rem]/card:col-start-auto'
        . ' @min-[36rem]/card:text-end';

    public const GRIP = 'inline-grid size-7 flex-none cursor-grab touch-none place-items-center rounded-control text-hint'
        . ' select-none hover:bg-control-hover hover:text-secondary group-hover/row:text-secondary active:cursor-grabbing'
        . ' focus-visible:text-ink';

    public const IDENTITY = 'flex min-w-0 items-center gap-3';

    public const IDENTITY_TEXT = 'grid min-w-0 justify-items-start gap-0.5';

    /** The section's sentence above the first card, while the section frame does not print it. */
    public const LEAD = 'm-0 px-5 pt-5 text-small text-secondary';

    /** An info tip after a column heading or label. */
    public const TIP = 'inline-grid size-5 cursor-help place-items-center rounded-full text-muted hover:text-ink'
        . ' focus-visible:text-ink';

    /** Add field: the search input with its icon, and the results under it. */
    public const ADD_FIELD = 'relative min-w-0 flex-1';

    public const ADD_ICON = 'pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-muted';

    public const ADD_RESULTS = 'absolute inset-x-0 top-[calc(100%+.375rem)] z-(--z-dropdown) flex max-h-96 flex-col'
        . ' overflow-hidden rounded-panel bg-surface shadow-(--shadow-float) ring-1 ring-line';

    public const ADD_LIST = 'm-0 grid min-h-0 flex-1 list-none auto-rows-max gap-0.5 overflow-y-auto overscroll-contain p-1.5';

    /** One result: the active one (keyboard or pointer) is tinted and shows "Add". */
    public const ADD_OPTION = 'group/option flex w-full min-w-0 cursor-pointer items-center gap-3 rounded-control px-1.5 py-1.5'
        . ' text-start aria-disabled:cursor-default data-active:bg-control-hover';

    public const ADD_OPTION_TEXT = 'grid min-w-0 flex-1 gap-0.5';

    public const ADD_OPTION_NAME = 'truncate font-medium text-ink [&_mark]:bg-transparent [&_mark]:font-semibold'
        . ' [&_mark]:text-accent-strong';

    public const ADD_OPTION_SUB = 'truncate text-caption text-muted [&_mark]:bg-transparent [&_mark]:font-semibold'
        . ' [&_mark]:text-accent-strong';

    public const ADD_OPTION_ADD = 'inline-flex flex-none items-center gap-1 text-small font-medium text-accent-strong'
        . ' opacity-0 group-data-active/option:opacity-100';

    public const ADD_FOOT = 'm-0 flex items-center justify-between gap-3 border-t border-line bg-subtle px-3 py-2'
        . ' text-caption text-muted';

    public const KEY = 'inline-grid h-4.5 min-w-4.5 place-items-center rounded-[4px] bg-surface px-1 font-sans text-caption'
        . ' text-secondary shadow-[inset_0_0_0_1px_var(--color-line)]';

    public const ADD_EMPTY = 'm-0 px-3 py-3 text-small text-secondary';

    /** Paste a list: a panel with a textarea, live counts and the add button; the caller places it (absolute). */
    public const PASTE = 'absolute z-(--z-dropdown) grid w-90 max-w-[calc(100vw-2rem)] gap-3 rounded-panel bg-surface p-4'
        . ' shadow-(--shadow-float) ring-1 ring-line';

    public const PASTE_SUMMARY = 'm-0 grid list-none gap-2 p-0 text-small text-secondary';

    public const PASTE_LINE = 'flex items-start gap-2 [&>svg]:mt-0.5 [&>svg]:size-4 [&>svg]:flex-none';

    public const PASTE_MISSING = 'flex max-h-30 flex-wrap gap-1 overflow-y-auto';

    public const CODE = 'rounded-[4px] bg-muted-surface px-1.5 font-mono text-caption text-ink';
}
