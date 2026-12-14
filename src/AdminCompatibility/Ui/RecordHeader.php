<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

/**
 * The parts of a record page header (design system Page header, Record and Scoped editor presets): the lead (back
 * link with the view you came from, record navigation), the title row with badges, the meta line (ID with copy,
 * facts separated by ·, the unsaved note last), the status line, the actions, and the slim bar that slides in once
 * the header has scrolled away. The page's wrapper is `group/editor`; the slim bar shows while the wrapper has
 * data-product-slim. See docs/ui-components.md.
 */
class RecordHeader
{
    public const HEADER = '@container/header grid min-w-0 gap-3';

    /** Title side and actions; under 560px the actions drop under the title and take the full width. */
    public const TOP = 'flex min-w-0 flex-wrap items-start gap-x-4 gap-y-3';

    public const LEFT = 'grid min-w-0 flex-[1_1_20rem] gap-2';

    public const LEAD = 'flex min-h-(--size-control-sm) min-w-0 flex-wrap items-center gap-x-3 gap-y-1';

    public const BACK = 'inline-flex min-w-0 items-center gap-1 rounded-control text-small font-medium text-secondary'
        . ' no-underline hover:text-ink hover:no-underline focus-visible:outline-2 focus-visible:outline-offset-2'
        . ' focus-visible:outline-focus';

    /** The view the list was in ("· Seating"), after the back link's text. */
    public const BACK_VIEW = 'font-normal text-muted before:content-[\'·\'] before:me-1';

    public const RECORD_NAV = 'inline-flex items-center gap-0.5 border-s border-line ps-1.5 ms-0.5';

    public const RECORD_STEP = 'inline-grid size-(--size-control-sm) flex-none cursor-pointer place-items-center'
        . ' rounded-control text-secondary hover:bg-control-hover hover:text-ink focus-visible:outline-2'
        . ' focus-visible:outline-focus aria-disabled:cursor-default aria-disabled:text-hint'
        . ' aria-disabled:hover:bg-transparent';

    /** "3 of 16"; hides under 560px. */
    public const RECORD_COUNT = 'mx-1 text-small whitespace-nowrap text-muted tabular-nums @max-[35rem]/header:hidden';

    public const TITLE_ROW = 'flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1';

    public const TITLE = 'm-0 min-w-0 text-title-lg font-bold tracking-[-.01em] wrap-anywhere text-ink'
        . ' @min-[48rem]/header:text-display';

    /**
     * The facts line. Its items are FACTs, each drawing the dot before it in the gap, so the gap is the dot's width
     * (.29em) with 6px on either side. The line is clipped at its start edge only: an item that wraps to the start of
     * a line takes its dot past that edge, so no line starts or ends with a dot.
     */
    public const META = 'm-0 flex min-w-0 flex-wrap items-center gap-x-[calc(.75rem+.29em)] gap-y-1 text-body'
        . ' text-secondary [clip-path:inset(-100vmax_-100vmax_-100vmax_0)]'
        . ' rtl:[clip-path:inset(-100vmax_0_-100vmax_-100vmax)]';

    /** The facts line in the smaller type of the category header. */
    public const META_SMALL = 'm-0 flex min-w-0 flex-wrap items-center gap-x-[calc(.75rem+.29em)] gap-y-0.5'
        . ' text-small text-secondary [clip-path:inset(-100vmax_-100vmax_-100vmax_0)]'
        . ' rtl:[clip-path:inset(-100vmax_0_-100vmax_-100vmax)]';

    /**
     * One item of a facts or status line, with the dot that separates it from the item before: drawn in the gap,
     * 6px from the item, and hidden from screen readers (empty alternative text).
     */
    public const FACT = 'relative before:pointer-events-none before:absolute before:inset-y-0 before:end-full'
        . ' before:me-1.5 before:flex before:items-center before:font-normal before:text-hint'
        // Double quotes: the build reads this file's text, so the class is written without escapes.
        . " before:content-['·'_/_'']";

    /** A dot printed as its own element between two items (aria-hidden); a facts line uses FACT instead. */
    public const SEPARATOR = 'text-hint';

    /** The record's ID (SKU, order number) with its copy button. */
    public const ID = 'inline-flex min-w-0 items-center gap-1';

    public const ID_VALUE = 'font-medium text-ink tabular-nums wrap-anywhere';

    public const COPY = 'inline-grid size-6 flex-none cursor-pointer place-items-center rounded-tile border-0'
        . ' bg-transparent text-muted hover:bg-control-hover hover:text-ink focus-visible:outline-2'
        . ' focus-visible:outline-focus data-copied:text-success';

    /** The unsaved note, last in the meta line and in the slim bar. */
    public const DIRTY = 'inline-flex items-center gap-1 text-small font-medium whitespace-nowrap text-warning';

    /** The slim bar's unsaved note: gives way on a phone with the name, so the actions keep the bar. */
    public const SLIM_DIRTY = self::DIRTY . ' @max-[35rem]/header:sr-only';

    /** One line for a dated or explained state: an icon, the state in bold, the details, a View link. */
    public const STATUS = 'm-0 flex min-w-0 flex-wrap items-center gap-x-[calc(.875rem+.29em)] gap-y-1 text-small'
        . ' text-secondary [clip-path:inset(-100vmax_-100vmax_-100vmax_0)]'
        . ' rtl:[clip-path:inset(-100vmax_0_-100vmax_-100vmax)]';

    /**
     * The status line's place: a row of its own under the title side and the actions, so it has the header's whole
     * width; a template moves it back above the actions where they drop under the title.
     */
    public const STATUS_ROW = 'order-1 -mt-1 basis-full';

    /**
     * One item of the status line (the state, a name, dates): the line wraps between items only. Every item but the
     * state is also a FACT (its dot sits in the gap, 8px after the item before); View and "+n more" end the last
     * item, so they never start a line.
     */
    public const STATUS_ITEM = 'inline-flex max-w-full min-w-0 items-center gap-1.5 whitespace-nowrap'
        . ' [&>span]:min-w-0 [&>span]:truncate';

    /** "+n more": quiet, a link to the same place as View, its tooltip naming the rest. */
    public const STATUS_MORE = 'ms-0.5 rounded-control text-muted no-underline hover:text-ink hover:underline focus-visible:outline-2'
        . ' focus-visible:outline-offset-2 focus-visible:outline-focus';

    public const STATUS_LINK = 'ms-0.5 rounded-control font-medium text-accent-strong underline underline-offset-2'
        . ' hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus';

    /** The actions keep their width; the title side gives way first. */
    public const ACTIONS_SLOT = 'flex min-w-0 flex-none @max-[35rem]/header:w-full @max-[35rem]/header:flex-auto';

    public const ACTIONS = 'flex min-w-0 flex-auto flex-wrap items-center justify-end gap-2'
        . ' @max-[35rem]/header:flex-nowrap @max-[35rem]/header:justify-start';

    /** The slim bar: sticky, no height of its own, so nothing under it moves when it slides in. */
    public const SLIMBAR = 'pointer-events-none sticky top-0 z-6 -mb-5 h-0 min-w-0 sm:-mb-6';

    public const SLIM =
        '@container/header pointer-events-auto invisible absolute -inset-x-[var(--ha-product-bleed,0px)] top-0 flex'
        . ' min-h-14 min-w-0 -translate-y-full items-center gap-x-3 border-b border-line bg-surface/85'
        . ' px-[max(1rem,var(--ha-product-bleed,0px))] py-2 opacity-0 backdrop-blur-md backdrop-saturate-150'
        . ' transition-[translate,opacity,visibility] duration-200 ease-out motion-reduce:transition-none'
        . ' group-data-[product-slim]/editor:visible group-data-[product-slim]/editor:translate-y-0'
        . ' group-data-[product-slim]/editor:opacity-100';

    public const SLIM_BACK = '-ms-1.5 inline-grid size-8 flex-none place-items-center rounded-control text-secondary'
        . ' hover:bg-control-hover hover:text-ink focus-visible:outline-2 focus-visible:outline-focus';

    /** On a phone the actions take the bar; the name gives way. */
    public const SLIM_TITLE = 'm-0 min-w-0 truncate text-large font-semibold text-ink @max-[35rem]/header:sr-only';

    /**
     * The record's tabs, the header's last row (order: Information, Invoices 1, Shipments 1…): underline tabs on a
     * 1px line, scrolling sideways on narrow screens, the hidden side fading out (data-scroll-start and
     * data-scroll-end, set by the page's script). The line is an inset shadow so the tabs' own lines cover it inside
     * the scroll box. Mark each tab group/tab; the current one has aria-current ("page", or "true" for an in-page
     * panel).
     */
    public const TABS = 'flex min-w-0 gap-5 overflow-x-auto overscroll-x-contain px-0.5'
        . ' shadow-[inset_0_-1px_0_var(--color-line)] [scrollbar-width:none]'
        . ' data-scroll-end:[mask-image:linear-gradient(90deg,#000_calc(100%-2rem),transparent)]'
        . ' data-scroll-start:[mask-image:linear-gradient(90deg,transparent,#000_2rem)]'
        // One class: the build finds classes in this file's text, so it is not split.
        . ' data-scroll-start:data-scroll-end:[mask-image:linear-gradient(90deg,transparent,#000_2rem,#000_calc(100%-2rem),transparent)]';

    public const TAB = 'group/tab relative inline-flex h-(--size-control-touch) flex-none cursor-pointer items-center'
        . ' gap-2 rounded-control text-body font-medium whitespace-nowrap text-secondary hover:text-ink'
        . ' after:absolute after:inset-x-0 after:bottom-0 after:h-0.5 after:origin-bottom after:scale-y-0'
        . ' after:bg-line-hover hover:after:scale-y-100'
        . ' aria-[current=true]:text-ink aria-[current=true]:after:scale-y-100 aria-[current=true]:after:bg-accent'
        . ' aria-[current=page]:text-ink aria-[current=page]:after:scale-y-100 aria-[current=page]:after:bg-accent'
        . ' focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-focus'
        . ' motion-safe:transition-colors motion-safe:after:transition-transform'
        . ' motion-safe:duration-(--duration-fast)';

    /** The number beside a tab's label; tinted on the current tab. */
    public const TAB_COUNT = 'inline-grid h-4.5 min-w-4.5 place-items-center rounded-pill bg-control-hover px-1.5'
        . ' text-caption font-medium text-muted tabular-nums'
        . ' group-aria-[current=true]/tab:bg-accent-subtle group-aria-[current=true]/tab:text-accent-strong'
        . ' group-aria-[current=page]/tab:bg-accent-subtle group-aria-[current=page]/tab:text-accent-strong';

    /** The header of a step page (order creation): back link and title, actions at the end, a rule below. */
    public const PAGE = 'flex flex-wrap items-end justify-between gap-3 border-b border-line pb-4';

    /** The header of a document page (invoice, credit memo, return): like PAGE with more room. */
    public const PAGE_WIDE = 'flex min-w-0 flex-wrap items-end justify-between gap-4 border-b border-line pb-5';

    /** The title in a PAGE header. */
    public const PAGE_TITLE = 'm-0 text-3xl font-semibold tracking-tight text-ink';

    /** The back link above a PAGE title. */
    public const PAGE_BACK = 'inline-flex min-h-8 items-center gap-2 text-sm font-medium text-muted hover:text-ink';
}
