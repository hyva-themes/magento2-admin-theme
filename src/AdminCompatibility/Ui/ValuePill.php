<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

/**
 * An attribute value as a quiet outlined pill, with its swatch when it has one: a colour (an SVG circle, so no
 * inline style is needed) or a small image. A row of them with the option's name before it (OPTION, NAME, PILLS)
 * shows an option and its values at a glance. See docs/ui-components.md.
 */
class ValuePill
{
    public const PILL = 'inline-flex h-6 max-w-full items-center gap-1.5 rounded-full bg-surface px-2.5 text-small'
        . ' leading-none whitespace-nowrap text-ink shadow-[inset_0_0_0_1px_var(--color-line)]';

    /** The 12px swatch: <svg viewBox="0 0 12 12"><circle cx="6" cy="6" r="5.5" fill="…"/></svg> or an <img>. */
    public const SWATCH = 'size-3 flex-none rounded-full object-cover ring-1 ring-ink/18';

    /** One option: its name, then its values' pills. */
    public const OPTION = 'flex min-w-0 flex-wrap items-start gap-x-4 gap-y-1';

    public const NAME = 'min-w-16 flex-none text-body leading-6 font-medium text-ink';

    public const PILLS = 'flex min-w-0 flex-1 flex-wrap gap-1.5';
}
