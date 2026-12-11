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

    public const META = 'm-0 flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-1 text-body text-secondary';

    public const SEPARATOR = 'text-hint';

    /** The record's ID (SKU, order number) with its copy button. */
    public const ID = 'inline-flex min-w-0 items-center gap-1';

    public const ID_VALUE = 'font-medium text-ink tabular-nums wrap-anywhere';

    public const COPY = 'inline-grid size-6 flex-none cursor-pointer place-items-center rounded-tile border-0'
        . ' bg-transparent text-muted hover:bg-control-hover hover:text-ink focus-visible:outline-2'
        . ' focus-visible:outline-focus data-copied:text-success';

    /** The unsaved note, last in the meta line and in the slim bar. */
    public const DIRTY = 'inline-flex items-center gap-1 text-small font-medium whitespace-nowrap text-warning';

    /** One line for a dated or explained state: an icon, the state in bold, the details, a View link. */
    public const STATUS = 'm-0 flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 text-small text-secondary';

    public const STATUS_LINK = 'rounded-control font-medium text-accent-strong underline underline-offset-2'
        . ' hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus';

    /** The actions keep their width; the title side gives way first. */
    public const ACTIONS_SLOT = 'flex min-w-0 flex-none @max-[35rem]/header:w-full @max-[35rem]/header:flex-auto';

    public const ACTIONS = 'flex min-w-0 flex-auto flex-wrap items-center justify-end gap-2'
        . ' @max-[35rem]/header:flex-nowrap @max-[35rem]/header:justify-start';

    /** The slim bar: sticky, no height of its own, so nothing under it moves when it slides in. */
    public const SLIMBAR = 'pointer-events-none sticky top-0 z-6 -mb-5 h-0 min-w-0 sm:-mb-6';

    public const SLIM = '@container/header pointer-events-auto invisible absolute -inset-x-[var(--ha-product-bleed,0px)] top-0 flex'
        . ' min-h-14 min-w-0 -translate-y-full items-center gap-x-3 border-b border-line bg-surface/85'
        . ' px-[max(1rem,var(--ha-product-bleed,0px))] py-2 opacity-0 backdrop-blur-md backdrop-saturate-150'
        . ' transition-[translate,opacity,visibility] duration-200 ease-out motion-reduce:transition-none'
        . ' group-data-[product-slim]/editor:visible group-data-[product-slim]/editor:translate-y-0'
        . ' group-data-[product-slim]/editor:opacity-100';

    public const SLIM_BACK = '-ms-1.5 inline-grid size-8 flex-none place-items-center rounded-control text-secondary'
        . ' hover:bg-control-hover hover:text-ink focus-visible:outline-2 focus-visible:outline-focus';

    /** On a phone the actions take the bar; the name gives way. */
    public const SLIM_TITLE = 'm-0 min-w-0 truncate text-large font-semibold text-ink @max-[35rem]/header:sr-only';

    /** The header of a step page (order creation): back link and title, actions at the end, a rule below. */
    public const PAGE = 'flex flex-wrap items-end justify-between gap-3 border-b border-line pb-4';

    /** The header of a document page (invoice, credit memo, return): like PAGE with more room. */
    public const PAGE_WIDE = 'flex min-w-0 flex-wrap items-end justify-between gap-4 border-b border-line pb-5';

    /** The title in a PAGE header. */
    public const PAGE_TITLE = 'm-0 text-3xl font-semibold tracking-tight text-ink';

    /** The back link above a PAGE title. */
    public const PAGE_BACK = 'inline-flex min-h-8 items-center gap-2 text-sm font-medium text-muted hover:text-ink';
}
