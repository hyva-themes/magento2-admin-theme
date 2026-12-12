<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

/**
 * The empty state of a card that is one list (customisable options, tier prices): on one line, a 40px icon tile, what
 * is missing in bold with one sentence on what it is for under it, and the action that adds the first one at the end.
 * Under 35rem of card width the action drops under the words. The card's own head keeps its title.
 *
 * ROOT > ICON (an icon, 20px), TEXT > TITLE + DESC, then ACTIONS (ControlClasses::button('small') buttons).
 */
class CardEmpty
{
    public const ROOT = 'flex min-w-0 flex-wrap items-start gap-x-4 gap-y-3';
    public const ICON = 'grid size-10 flex-none place-items-center rounded-tile bg-subtle text-secondary'
        . ' [&>svg]:size-5';
    public const TEXT = 'grid min-w-0 flex-1 basis-48 gap-0.5 pt-0.5';
    /** The card title's look (section-frame.card-title): an override of card.title reaches it too. */
    public const TITLE = SectionFrame::CARD_TITLE;
    public const DESC = 'm-0 text-small text-secondary';

    /** A one-line empty state in a tinted box (no matches, nothing set up). */
    public const INLINE = 'rounded-panel bg-subtle px-4.5 py-5 text-sm text-muted';
    public const ACTIONS = 'flex flex-wrap items-center gap-2 @max-[35rem]/card:basis-full @max-[35rem]/card:ps-14';
}
