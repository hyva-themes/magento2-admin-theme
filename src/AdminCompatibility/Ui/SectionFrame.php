<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

/**
 * The section frame of a record page (Framed, inset): a grey frame with the section's title in its band and the
 * section's cards 4px in, on the surface colour, as one block.
 *
 * The page shell prints FRAMES, FRAME, BAND, TITLE and DESC; a section's own template prints only CARDs inside the
 * CARDS block. See docs/ui-components.md.
 */
class SectionFrame
{
    /** The stack of sections, 20px apart. */
    public const FRAMES = 'grid min-w-0 content-start gap-5';

    /** A section: the grey frame (radius-lg) with a 1px line. */
    public const FRAME = 'grid min-w-0 scroll-mt-4 rounded-panel border border-line bg-subtle';

    /** The frame's band: the title (and an optional description), lined up with the cards' text. */
    public const BAND = 'flex min-w-0 flex-wrap items-center gap-x-2 gap-y-0.5 px-5.75 pt-4 pb-3 has-[>p]:pb-4';

    public const TITLE = 'm-0 min-w-0 text-large font-semibold text-ink';

    /** Optional one-line description in the band. */
    public const DESC = 'm-0 basis-full text-small text-secondary';

    /**
     * The white block of cards, 4px in from the frame's outer edge (radius-md). The first card takes its top
     * corners, the last its bottom corners; a 1px line separates the cards. A table or list that ends the last card
     * follows the inner corners (its last child gets the inner radius).
     */
    public const CARDS = 'mx-0.75 mb-0.75 min-w-0 divide-y divide-line rounded-control border border-line bg-surface'
        . ' shadow-(--shadow-control) [&>:last-child>:last-child]:rounded-b-[calc(var(--radius-control)-1px)]';

    /** One card in the block. Container for FIELD_GRID. */
    public const CARD = '@container/card min-w-0';

    public const CARD_HEAD = 'flex min-w-0 flex-wrap items-start justify-between gap-x-3 gap-y-1 px-5 pt-5';

    public const CARD_TITLE = 'm-0 text-body font-semibold text-ink';

    public const CARD_DESC = 'm-0 mt-0.5 text-small text-secondary';

    /** Buttons or links on the right of a card head. */
    public const CARD_ACTIONS = 'ms-auto flex shrink-0 flex-wrap items-center gap-2';

    public const CARD_BODY = 'grid min-w-0 gap-4 px-5 pt-3 pb-6 first:pt-5';

    /** A list of rows in a card body, like the Schedule section's updates. */
    public const ROWS = 'm-0 grid list-none gap-2 p-0';

    /** One row: an icon, a name with one line under it, and buttons on the right that drop under the text when narrow. */
    public const ROW = 'flex flex-wrap items-center gap-x-3 gap-y-2 rounded-control border border-line px-3 py-2.5';

    public const ROW_ICON = 'size-4 flex-none text-accent-strong';

    public const ROW_TEXT = 'grid min-w-0 flex-1 gap-0.5';

    public const ROW_NAME = 'font-semibold wrap-anywhere text-ink';

    public const ROW_DESC = 'text-small wrap-anywhere text-secondary';

    public const ROW_ACTIONS = 'flex shrink-0 items-center gap-2';

    /** Two columns of fields, one under 560px. Give a field `col-span-full` to span both. */
    public const FIELD_GRID = 'grid min-w-0 grid-cols-1 gap-x-5 gap-y-4 @min-[35rem]/card:grid-cols-2';

    /** A plain bordered panel on the page surface (order review, shipping and payment panels). */
    public const PANEL = 'min-w-0 rounded-panel border border-line bg-surface';

    /** The heading at the top of a PANEL. */
    public const PANEL_TITLE = 'm-0 px-4 py-3 text-base font-semibold text-ink';
}
