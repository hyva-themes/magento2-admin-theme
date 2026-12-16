<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

/**
 * Upload zones for an image or a file (Record inputs I-13a, design system Image upload), and their progress:
 * - U1 zone (ZONE): the whole zone is the button, "Drag and drop or click to upload" and what is accepted under it;
 *   "From the gallery" may sit in its corner (ZONE_CORNER) where the Media Gallery can be opened;
 * - U3 row (ROW): the compact version for a small form or a second image, "From the gallery" at its end;
 * - progress (PROGRESS…): the file name, the percentage, a bar and Cancel, in place of the zone.
 * A zone shows its dragging-over state while it has data-drag, and its disabled state while it has data-disabled.
 * Once a file is chosen the zone becomes an Image row (ImageRow). file-field.js draws these around any
 * <input type="file"> marked with FileField::attribute(). See docs/ui-components.md.
 */
class ImageUpload
{
    public const ZONE = 'ha-file-zone relative grid min-h-48 w-full min-w-0 cursor-pointer content-center'
        . ' justify-items-center'
        . ' gap-3 rounded-panel border border-dashed border-line-strong bg-subtle p-6 text-center text-body text-ink'
        . ' hover:border-line-hover hover:bg-muted-surface'
        . ' has-[input:focus-visible]:outline-2 has-[input:focus-visible]:outline-offset-2'
        . ' has-[input:focus-visible]:outline-focus'
        . ' data-[drag]:border-solid data-[drag]:border-accent data-[drag]:bg-accent-subtle'
        . ' data-[drag]:shadow-[0_0_0_3px_var(--color-accent-muted)] data-[error]:border-danger'
        . ' data-[disabled]:cursor-not-allowed data-[disabled]:border-line data-[disabled]:bg-muted-surface'
        . ' data-[disabled]:text-disabled'
        . ' motion-safe:transition-[background-color,border-color,box-shadow] motion-safe:duration-(--duration-fast)';

    /** The zone while a file uploads: solid and quiet, holding PROGRESS. */
    public const ZONE_BUSY = 'cursor-default border-solid border-line hover:border-line hover:bg-subtle';

    /** The icon plate in the zone; it lifts while a file is dragged over. */
    public const ICON = 'grid size-10 flex-none place-items-center rounded-control bg-surface text-secondary'
        . ' shadow-[inset_0_0_0_1px_var(--color-line),var(--shadow-control)] [&>svg]:size-5'
        . ' [:hover>&]:text-ink [[data-drag]_&]:-translate-y-0.5 [[data-drag]_&]:text-accent-strong'
        . ' [[data-disabled]_&]:text-disabled motion-safe:transition-transform motion-safe:duration-(--duration-fast)';

    public const ICON_SMALL = 'grid size-8 flex-none place-items-center rounded-tile bg-surface text-secondary'
        . ' shadow-[inset_0_0_0_1px_var(--color-line),var(--shadow-control)] [&>svg]:size-4'
        . ' [[data-drag]_&]:text-accent-strong [[data-disabled]_&]:text-disabled';

    /** The two lines: what to do, and what is accepted (types, size, paste). */
    public const MESSAGE = 'grid min-w-0 gap-0.5';

    public const TITLE = 'font-medium text-ink [[data-drag]_&]:text-accent-strong [[data-disabled]_&]:text-disabled';

    public const HINT = 'text-small text-muted [[data-disabled]_&]:text-disabled';

    /** "From the gallery" in the zone's corner once the zone is wide enough (the field wrapper is a container). */
    public const ZONE_CORNER = '@min-[30rem]:absolute @min-[30rem]:end-2 @min-[30rem]:bottom-2';

    /** U3: one compact row. ROW_BUTTON is the part that uploads; "From the gallery" follows it. */
    public const ROW = 'ha-file-zone relative flex min-w-0 items-center gap-2 rounded-control border border-dashed'
        . ' border-line-strong bg-subtle p-1.5 text-body hover:border-line-hover'
        . ' has-[input:focus-visible]:outline-2 has-[input:focus-visible]:outline-offset-2'
        . ' has-[input:focus-visible]:outline-focus'
        . ' data-[drag]:border-solid data-[drag]:border-accent data-[drag]:bg-accent-subtle data-[error]:border-danger'
        . ' data-[disabled]:cursor-not-allowed data-[disabled]:border-line data-[disabled]:bg-muted-surface'
        . ' motion-safe:transition-[background-color,border-color] motion-safe:duration-(--duration-fast)';

    public const ROW_BUTTON = 'flex min-w-0 flex-1 cursor-pointer items-center gap-3 rounded-tile p-1.5 text-start'
        . ' [[data-disabled]_&]:cursor-not-allowed';

    /** Progress: the name and percentage on one line, the bar under them, Cancel at the end. */
    public const PROGRESS = 'grid w-full max-w-96 min-w-0 grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-2'
        . ' text-start';

    public const PROGRESS_TEXT = 'flex min-w-0 justify-between gap-3 text-small text-secondary';

    public const PROGRESS_NAME = 'font-medium truncate text-ink';

    public const PROGRESS_BAR = 'col-start-1 h-1 overflow-hidden rounded-full bg-muted-surface';

    /** The bar's fill: its width is the percentage (set by the script). */
    public const PROGRESS_FILL = 'block h-full w-0 rounded-full bg-accent motion-safe:transition-[width]'
        . ' motion-safe:duration-(--duration-base)';

    public const PROGRESS_CANCEL = 'col-start-2 row-span-2 row-start-1';
}
