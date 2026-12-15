<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

class EditorToolbar
{
    public const IDENTITY = 'flex min-w-0 items-center gap-1.5 [grid-area:identity] sm:gap-2.5';
    public const TITLE = 'min-w-0 truncate text-xl/tight font-bold tracking-[-.015em] text-ink sm:text-[1.75rem]/tight';
    public const META = 'flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 text-xs leading-tight';

    /** The header of an editor page above its toolbar: title and meta line. */
    public const HEADER = 'ha-editor-header grid min-w-0 gap-2';

    /** The meta line under an editor HEADER title. */
    public const HEADER_META = 'ha-editor-meta flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 text-small'
        . ' text-muted';
}
