<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

/**
 * The order page's action dialogs (Order view, Backstage repaint: the Ship, Invoice and Cancel dialogs): sections with
 * a small heading and a quiet count, items as a list in a hairline box, the email choice set apart by a line, and a
 * summary at the start of the footer. Styles named `order-dialog.*`.
 */
class OrderDialog
{
    // The dialog box: wide enough for a quantity beside an item's name; a confirmation keeps the confirm size.
    public const DIALOG = 'ha-dialog-form';
    public const CONFIRM = 'ha-dialog-confirm';
    // The body: 24px between sections (the design's od-db), the dialog's usual insets.
    public const BODY = 'grid min-h-0 flex-1 content-start gap-6 overflow-y-auto overscroll-contain px-6 pb-6'
        . ' text-body text-secondary max-sm:px-5 max-sm:pb-5';
    public const SECTION = 'm-0 grid min-w-0 gap-3 border-0 p-0';
    // The heading and, on the same baseline at its end, a quiet fact ("3 to ship", the shipping method).
    public const HEADING = 'm-0 flex w-full flex-wrap items-baseline justify-between gap-x-3 p-0 text-body font-semibold'
        . ' text-ink';
    public const HEADING_META = 'text-small font-normal text-muted';
    public const LIST = 'm-0 grid list-none rounded-panel p-0 shadow-[inset_0_0_0_1px_var(--color-line)]';
    // An item: its thumbnail, its name and line, then what is asked of it (od-dlist li).
    public const ROW = 'grid min-w-0 grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-3 p-3 not-first:border-t'
        . ' not-first:border-line';
    // The product's picture in a 40px tile, sized before it loads (rthumb od-th); a package where there is none.
    public const THUMB = 'grid size-10 flex-none place-items-center overflow-hidden rounded-tile bg-subtle'
        . ' text-muted';
    public const ROW_TEXT = 'grid min-w-0';
    public const ROW_OPTION = 'text-small font-medium text-muted wrap-anywhere';
    public const ROW_NAME = 'font-medium wrap-anywhere text-ink';
    public const ROW_META = 'text-small text-muted wrap-anywhere tabular-nums';
    public const ROW_AMOUNT = 'text-ink tabular-nums';
    public const ROW_END = 'grid justify-items-end gap-1.5';
    // A quantity: a small field joined to "of 3", 96px together.
    public const QTY = 'flex w-28 min-w-0 items-stretch';
    public const QTY_INPUT = 'ha-input min-w-0 flex-1 rounded-s-control-sm rounded-e-none border border-line-strong'
        . ' bg-surface px-2 py-1 text-end text-small tabular-nums min-h-(--size-control-sm)'
        . ' pointer-coarse:min-h-(--size-field) focus-visible:relative focus-visible:z-1 [appearance:textfield]'
        . ' [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none';
    public const QTY_ADDON = '-ms-px flex shrink-0 items-center rounded-e-control-sm border border-line-strong bg-subtle px-2'
        . ' text-small whitespace-nowrap text-muted tabular-nums';
    // The comment and the email, set apart by a line (od-dnote).
    public const NOTE = 'grid gap-4 border-t border-line pt-5';
    // A switch row: the label and its line on the left, the switch on the label's line at the end.
    public const SWITCH_ROW = 'flex cursor-pointer items-start justify-between gap-4 has-disabled:cursor-not-allowed'
        . ' has-disabled:opacity-60';
    public const SWITCH_TEXT = 'grid gap-0.5 text-body text-ink';
    public const SWITCH_HINT = 'text-small text-muted';
    // Tracking in the Ship dialog: Carrier and Tracking number side by side (field-grid), on one column when narrow.
    public const TRACK_ROW = 'grid min-w-0 gap-3 sm:grid-cols-2';
    public const NOTES = 'm-0 grid list-disc gap-1.5 ps-5 text-body text-secondary marker:text-muted';
    public const FOOT_SUMMARY = 'me-auto text-small text-muted';
    public const ERROR = 'm-0 rounded-control bg-danger-subtle px-3 py-2 text-small text-danger wrap-anywhere'
        . ' focus-visible:outline-2 focus-visible:outline-focus';
    public const STATUS = 'm-0 text-small text-muted empty:hidden';
    // While Magento's form loads: three quiet bars where the sections will be.
    public const LOADING = 'grid gap-3 motion-safe:animate-pulse';
    public const LOADING_BAR = 'h-11 rounded-control bg-subtle';
}
