<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

use Hyva\AdminShell\Ui\ControlClasses;

/**
 * Repeating rows (design system RepeatingRows, Record inputs I-21): a compact table of inputs such as tier prices or
 * gift card amounts. Column headings above the rows from 35rem of container width; under it each row is a small grid
 * with its first cell on a line of its own and the headings move into each input's aria-label ("Price, row 2").
 * The remove button is neutral at rest and red on hover; "Add a …" sits under the rows as a tertiary button.
 *
 * Put FRAME on the wrapper (it is the size container), HEAD on the heading row and ROW on each row, both with the
 * same grid-template-columns from 35rem (an @min-[35rem]:grid-cols-[…] class of the template's own), and FIRST on
 * the first cell of a row that has more than one input.
 */
class RepeatingRows
{
    public const FRAME = '@container grid min-w-0 gap-2';
    public const HEAD = 'hidden min-w-0 items-end gap-x-3 pe-[calc(var(--size-control)+.75rem)] text-small font-medium'
        . ' text-muted @min-[35rem]:grid';
    public const ROWS = 'grid min-w-0 gap-2 empty:hidden';
    public const ROW = 'grid min-w-0 grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-2'
        . ' @max-[35rem]:border-b @max-[35rem]:border-line @max-[35rem]:pb-3 @max-[35rem]:last:border-0'
        . ' @max-[35rem]:last:pb-0';
    // The row's inputs: a grid of their own beside the remove button; under 35rem they join the row's grid, so the
    // first cell (FIRST) takes a line and the next shares the second line with the remove button.
    public const CELLS = 'grid min-w-0 items-center gap-x-3 gap-y-2 @max-[35rem]:contents';
    public const FIRST = '@max-[35rem]:col-span-full';
    public const REMOVE = 'inline-grid size-(--size-control) flex-none cursor-pointer place-items-center'
        . ' rounded-control'
        . ' border-0 bg-transparent p-0 text-muted hover:bg-danger-subtle hover:text-danger focus-visible:text-danger'
        . ' focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus'
        . ' disabled:cursor-not-allowed'
        . ' disabled:opacity-50 motion-safe:transition-colors motion-safe:duration-(--duration-fast)'
        . ' pointer-coarse:size-11';
    public const ADD = 'ha-button ha-button-quiet inline-flex min-h-(--size-control-sm) w-fit cursor-pointer'
        . ' items-center'
        . ' gap-1.5 rounded-control-sm border border-transparent bg-transparent px-2 py-1 text-small font-[560]'
        . ' text-ink ha-accent-hover';
    /** Help text's look (control.help). */
    public const EMPTY = ControlClasses::HELP;

    // Rows whose inputs take more than one line (category permissions): a hairline between rows, captions above the
    // inputs (CELL), two to a line from 35rem, and the remove button level with the first inputs. LINE lists further
    // inputs under them, one per line with its caption beside it from 35rem (LINE_CELL).
    public const ROWS_STACKED = 'grid min-w-0 gap-4 empty:hidden [&>:not([hidden])~:not([hidden])]:border-t'
        . ' [&>:not([hidden])~:not([hidden])]:border-line [&>:not([hidden])~:not([hidden])]:pt-4';
    public const ROW_STACKED = 'grid min-w-0 grid-cols-[minmax(0,1fr)_auto] items-start gap-x-3 [&>:last-child]:mt-6';
    public const CELLS_STACKED = 'grid min-w-0 grid-cols-1 gap-3 @min-[35rem]:grid-cols-2';
    public const CELL = 'grid min-w-0 content-start gap-1.5';
    public const LINE = 'col-span-full grid min-w-0 gap-3 @min-[35rem]:gap-2';
    public const LINE_CELL = 'grid min-w-0 items-center gap-x-3 gap-y-1.5'
        . ' @min-[35rem]:grid-cols-[minmax(9rem,12rem)_minmax(0,1fr)]';
}
