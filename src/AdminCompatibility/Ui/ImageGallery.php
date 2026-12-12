<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

/**
 * Several images in an order (Record inputs I-14, design system Image gallery): square tiles in a grid, the label
 * (Magento's alt text) under each, a Main badge, a "⋯" menu per image (ControlClasses::ROW_MORE, shown on hover or
 * focus) and an Add images tile at the end. Used by the product gallery (product/widgets/gallery.phtml).
 * See docs/ui-components.md.
 */
class ImageGallery
{
    /** The grid of tiles (an <ol>): 104px at least, 8px apart. */
    public const GRID = 'm-0 grid min-w-0 list-none grid-cols-[repeat(auto-fill,minmax(6.5rem,1fr))] items-start gap-2'
        . ' p-0';

    /**
     * One image: its thumbnail and its label. group/row so ControlClasses::ROW_MORE shows on hover and focus. While
     * dragged it fades; the tile it lands on shows a line on the side it lands on; picked up from the keyboard it is
     * lifted with an accent ring.
     */
    public const ITEM = 'group/row relative grid min-w-0 content-start gap-1 text-caption text-secondary'
        . ' data-[gallery-dragging]:opacity-50'
        . ' data-[gallery-drop]:before:absolute data-[gallery-drop]:before:inset-y-0 data-[gallery-drop]:before:w-0.5'
        . " data-[gallery-drop]:before:rounded-pill data-[gallery-drop]:before:bg-accent data-[gallery-drop]:before:content-['']"
        . ' data-[gallery-drop=before]:before:-start-[0.3125rem] data-[gallery-drop=after]:before:-end-[0.3125rem]';

    /** The square thumbnail, a button that is the drag handle (Space picks it up from the keyboard). */
    public const THUMB = 'relative grid aspect-square w-full min-w-0 cursor-grab place-items-center overflow-hidden'
        . ' rounded-tile'
        . ' border-0 bg-muted-surface p-0 text-muted select-none touch-manipulation outline-offset-2'
        . ' focus-visible:outline-2 focus-visible:outline-focus active:cursor-grabbing'
        . ' disabled:cursor-default group-data-[gallery-lifted]/row:outline-2'
        . ' group-data-[gallery-lifted]/row:outline-accent'
        . ' group-data-[gallery-dragging]/row:shadow-(--shadow-lifted) [&>svg]:size-6';

    /** The image inside the thumbnail; a hidden image is greyed. */
    public const IMAGE = 'pointer-events-none absolute inset-0 size-full object-cover'
        . ' motion-safe:transition-[opacity,filter]'
        . ' motion-safe:duration-(--duration-fast) group-data-[gallery-hidden]/row:opacity-40'
        . ' group-data-[gallery-hidden]/row:grayscale';

    /** The label under the thumbnail; "No alt text" in the hint colour when there is none. */
    public const LABEL = 'min-h-4 truncate text-caption text-secondary data-[empty]:text-hint';

    /** The Main badge on the main image's thumbnail. */
    public const MAIN = 'pointer-events-none absolute start-1 top-1 inline-flex h-4.5 items-center rounded-full'
        . ' bg-accent-subtle'
        . ' px-1.5 text-micro font-medium text-accent-strong';

    /** Small marks at the thumbnail's bottom start: Video, Hidden. */
    public const MARKS = 'pointer-events-none absolute start-1 bottom-1 flex max-w-[calc(100%-0.5rem)] flex-wrap gap-1';

    public const MARK = 'inline-flex h-4.5 items-center gap-1 rounded-full bg-surface/90 px-1.5 text-micro font-medium'
        . ' text-secondary shadow-[0_0_0_1px_var(--color-line)] [&>svg]:size-3 [&>svg]:flex-none';

    /** The "⋯" trigger's place on the thumbnail (ControlClasses::ROW_MORE inside). */
    public const MORE = 'absolute end-1 top-1';

    /** The last tile: adds images (a menu: Upload, From the gallery, Add a video); files dropped on it upload. */
    public const ADD = 'grid aspect-square w-full min-w-0 cursor-pointer content-center justify-items-center gap-1'
        . ' rounded-tile'
        . ' border border-dashed border-line-strong bg-transparent p-2 text-center text-caption font-medium'
        . ' text-secondary'
        . ' outline-offset-2 hover:border-line-hover hover:bg-subtle aria-expanded:border-line-hover'
        . ' aria-expanded:bg-subtle'
        . ' focus-visible:outline-2 focus-visible:outline-focus motion-safe:transition-colors'
        . ' motion-safe:duration-(--duration-fast)'
        . ' data-[gallery-dropping]:border-solid data-[gallery-dropping]:border-accent'
        . ' data-[gallery-dropping]:bg-accent-subtle'
        . ' data-[gallery-dropping]:text-accent-strong [&>svg]:size-5 [&>svg]:text-muted';

    /** An upload in progress, in place of the tile it becomes: the name, a bar, the percentage and Cancel. */
    public const UPLOADING = 'grid aspect-square w-full min-w-0 content-center gap-1.5 rounded-tile border border-line'
        . ' bg-subtle p-2'
        . ' text-caption text-secondary';

    /** A removed image keeps its place until saved, with Undo. */
    public const REMOVED = 'grid aspect-square w-full min-w-0 content-center justify-items-center gap-1.5 rounded-tile'
        . ' border'
        . ' border-dashed border-line bg-subtle p-2 text-center text-caption text-muted';
}
