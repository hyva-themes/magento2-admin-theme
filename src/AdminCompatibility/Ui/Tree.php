<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

/**
 * The Tree (Hum Backstage P-01) in navigate mode: a searchable hierarchy whose rows are links, with the chevron in a
 * 20px box, guides under it, an optional count and status icons, and a "⋯" that shows on hover or focus.
 *
 * Markup (see docs/ui-components.md, "Tree"):
 *   ul[role=tree].TREE > li[role=none] > div.ROW (data-current on the current one)
 *       > button.TWISTY | span.SPACER, a[role=treeitem].NAME, …COUNT, button.MORE
 *     li > ul[role=group].GROUP for the children.
 * ui-tree.js adds the keyboard (arrows, Home, End, Enter, Shift+F10) to any [data-ui-tree].
 */
class Tree
{
    public const TREE = 'grid min-w-0 gap-px';

    /** Children: the guide runs under the parent's chevron; rows start 6px right of it. */
    public const GROUP = 'grid min-w-0 gap-px ms-2.5 border-s border-line ps-1.5 group-hover/branch:border-line-strong';

    public const ROW = 'group/row relative flex min-h-8 min-w-0 items-center gap-0.5 rounded-tile pe-1 text-body'
        . ' text-ink'
        . ' hover:bg-control-hover has-[[data-ui-tree-more][aria-expanded=true]]:bg-control-hover'
        . ' data-current:bg-accent-subtle data-current:font-medium data-current:text-accent-strong'
        . ' data-current:hover:bg-accent-subtle pointer-coarse:min-h-11';

    public const TWISTY = 'relative z-1 grid size-5 shrink-0 cursor-pointer place-items-center rounded-tile border-0'
        . ' bg-transparent p-0'
        . ' text-muted hover:text-ink';

    public const SPACER = 'size-5 shrink-0';

    /** The row's link: it covers the whole row, so the row is one click target; buttons sit above it. */
    public const NAME = 'min-w-0 flex-1 truncate py-1.5 ps-1 text-current no-underline outline-none hover:no-underline'
        . ' after:absolute after:inset-0 after:rounded-tile after:content-[""]'
        . ' focus-visible:after:shadow-[inset_0_0_0_2px_var(--color-focus)]';

    /**
     * A row for something that does not exist yet (the category being added): dashed accent edge, accent name, a
     * "New" badge (NEW_BADGE) at the end. Not a link; it carries aria-current and aria-selected.
     */
    public const NEW_ROW = 'relative flex min-h-8 min-w-0 items-center gap-0.5 rounded-tile border border-dashed'
        . ' border-accent'
        . ' bg-accent-subtle pe-1.5 text-body font-medium text-accent-strong pointer-coarse:min-h-11';

    public const NEW_BADGE = 'ms-1 inline-flex h-5 shrink-0 items-center rounded-full bg-accent-muted px-1.5'
        . ' text-caption'
        . ' font-semibold text-accent-strong';

    public const NAME_DISABLED = 'text-muted group-data-current/row:text-accent-strong';

    /** A quiet count: own products. Tinted on the current row. */
    public const COUNT = 'ms-1 inline-grid h-5 min-w-5 shrink-0 place-items-center rounded-full bg-muted-surface px-1.5'
        . ' text-caption font-medium tabular-nums text-secondary'
        . ' group-data-current/row:bg-accent-muted group-data-current/row:text-accent-strong';

    public const STATUS = 'relative z-1 inline-grid size-5 shrink-0 place-items-center text-muted';

    /** The row's "⋯": on hover, focus inside or while its menu is open; always on touch. */
    public const MORE = 'relative z-1 ms-0.5 inline-grid size-6 shrink-0 cursor-pointer place-items-center rounded-tile'
        . ' border-0'
        . ' bg-transparent p-0 text-secondary opacity-0 hover:bg-control-hover hover:text-ink'
        . ' group-hover/row:opacity-100 group-focus-within/row:opacity-100 group-data-current/row:opacity-100'
        . ' focus-visible:opacity-100 aria-expanded:opacity-100 aria-expanded:text-ink pointer-coarse:size-9'
        . ' pointer-coarse:opacity-100'
        . ' focus-visible:outline-2 focus-visible:outline-focus';

    /** A grip in its own gutter at the tree's left edge, the same for every level. */
    public const GRIP = 'absolute -start-5 top-1/2 z-1 grid h-6 w-4 -translate-y-1/2 cursor-grab touch-none'
        . ' place-items-center'
        . ' rounded-tile border-0 bg-transparent p-0 text-muted opacity-0 hover:text-ink active:cursor-grabbing'
        . ' group-hover/row:opacity-100 focus-visible:opacity-100 pointer-coarse:hidden';
}
