<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

use Hyva\AdminShell\Ui\ControlClasses;
use Hyva\AdminShell\Ui\Styles;

/**
 * One image or file, chosen (Record inputs I-13b and I-23, design system Image row): a thumbnail (or a tile with the
 * file's type for anything that is not an image), the file name, a line with its size and alt text, then Replace (a
 * menu: Upload, From the gallery) and a neutral remove that turns red on hover. file-field.js draws it for a chosen
 * file and FileField::current() for a stored one. See docs/ui-components.md.
 */
class ImageRow
{
    /** Narrow, the actions wrap under the name, at the end. */
    public const ROW = 'group/current flex min-w-0 flex-wrap items-center gap-x-3 gap-y-2 rounded-control bg-surface'
        . ' p-2'
        . ' shadow-[inset_0_0_0_1px_var(--color-line)]';

    /** 64 × 48, the image covers it; a link to the full image where there is one. */
    public const THUMB = 'relative grid h-12 w-16 flex-none place-items-center overflow-hidden rounded-tile'
        . ' bg-muted-surface'
        . ' text-muted [&>svg]:size-5';

    public const IMAGE = 'absolute inset-0 size-full object-cover';

    /** A file that is not an image: its type from the end of its name ("PDF"), on a quiet tile. */
    public const FILE_TYPE = 'relative grid h-12 w-16 flex-none place-items-center rounded-tile bg-muted-surface'
        . ' text-micro'
        . ' font-semibold tracking-wide text-secondary uppercase';

    public const TEXT = 'grid min-w-0 flex-1 basis-40';

    public const NAME = 'truncate font-medium text-ink';

    /** "2400 × 1800 · 640 KB · alt text: “…”" or "No alt text". */
    public const META = 'truncate text-small text-muted tabular-nums';

    public const ACTIONS = 'ms-auto flex flex-none items-center gap-1';

    /** Remove: neutral at rest, red on hover; the image can be chosen again. */
    public const REMOVE = 'text-muted hover:bg-danger-subtle! hover:text-danger focus-visible:text-danger';

    /**
     * The classes of an image row's Remove button.
     *
     * @param Styles|null $styles the theme's styles (`$viewModels->require(Styles::class)`). Always pass them:
     *     calling without them is deprecated and prints the default classes, which a theme's overrides cannot reach
     * @return string
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- A class helper for templates, like ControlClasses.
    public static function removeButton(?Styles $styles = null): string
    {
        return $styles
            ? $styles->button('small', 'quiet', true) . ' ' . $styles->get('image-row.remove')
            : ControlClasses::button('small', 'quiet', true) . ' ' . self::REMOVE;
    }

    /**
     * The classes of an image row's Replace button.
     *
     * @param Styles|null $styles the theme's styles (`$viewModels->require(Styles::class)`). Always pass them:
     *     calling without them is deprecated and prints the default classes, which a theme's overrides cannot reach
     * @return string
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- A class helper for templates, like ControlClasses.
    public static function replaceButton(?Styles $styles = null): string
    {
        return $styles ? $styles->button('small') : ControlClasses::button('small');
    }
}
