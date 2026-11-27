<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

final class EditorToolbar
{
    public const FRAME = 'ha-editor-toolbar sticky top-0 z-4 -mx-(--page-gutter) grid min-h-15 min-w-0 items-center'
        . ' gap-x-2 gap-y-1 px-(--page-gutter) py-1 @min-[43rem]:gap-x-4 @min-[43rem]:py-2';

    public const IDENTITY = 'flex min-w-0 items-center gap-1.5 [grid-area:identity] sm:gap-2.5';
    public const TITLE = 'min-w-0 truncate text-xl/tight font-bold tracking-[-.015em] text-ink sm:text-[1.75rem]/tight';
    public const META = 'flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 text-xs leading-tight';
    public const ACTIONS = 'flex min-w-0 items-center justify-end gap-1.5 border-line [grid-area:save] sm:gap-2';
    public const ACTIONS_WITH_CONTEXT = self::ACTIONS . ' @min-[43rem]:border-s @min-[43rem]:ps-4';
    public const CONTEXT = 'flex min-w-0 items-end gap-2 border-line [grid-area:context]'
        . ' @max-[43rem]:border-t @max-[43rem]:pt-1 @min-[43rem]:gap-2.5';
    public const CONTEXT_FIELD = 'grid min-w-0 flex-1 gap-1';
    public const CONTEXT_LABEL = 'ps-0.5 text-xs leading-none font-medium text-muted';
    public const CONTEXT_CONTROL = 'min-w-0 @min-[43rem]:w-36 @min-[58rem]:w-44';
}
