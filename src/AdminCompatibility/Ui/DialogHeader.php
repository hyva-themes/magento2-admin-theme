<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

use Magento\Framework\Phrase;
use Magento\Framework\View\Element\Template;

/**
 * The head of a dialog (design system Dialog): the title, an optional one-line description under it, and the close
 * button with its accessible name and tooltip. Optional slots: `leading` (an image or icon before the title), `after`
 * (more lines under the description) and `trailing` (controls before the close button).
 *
 * The head itself is `control.dialog-head` (alias `dialog.head`), the title `control.dialog-title`, the description
 * `control.dialog-desc` and the close button `control.dialog-close`; the constants here are the blocks around them.
 * Print it with render(); see docs/ui-components.md.
 */
class DialogHeader
{
    /** The title and description, beside the close button. */
    public const TEXT = 'min-w-0 flex-1';

    /** With a leading image or icon: the image and the text block, centred on one line. */
    public const LEAD = 'flex min-w-0 flex-1 items-center gap-3';

    /** The text block beside a leading image or icon. */
    public const LEAD_TEXT = 'grid min-w-0';

    /**
     * Print a dialog head.
     *
     * @param array{
     *     title?: Phrase|string|null,
     *     titleHtml?: string,
     *     titleId?: string,
     *     titleTag?: string,
     *     titleClass?: string,
     *     titleAttributes?: array<string, Phrase|string|int|bool|null>,
     *     description?: Phrase|string|null,
     *     descriptionId?: string,
     *     descriptionClass?: string,
     *     descriptionAttributes?: array<string, Phrase|string|int|bool|null>,
     *     leading?: string,
     *     after?: string,
     *     trailing?: string,
     *     close?: false|array{
     *         label?: Phrase|string,
     *         type?: string|null,
     *         value?: string,
     *         form?: string,
     *         dialogForm?: bool,
     *         autofocus?: bool,
     *         attributes?: array<string, Phrase|string|int|bool|null>
     *     },
     *     tag?: string,
     *     class?: string,
     *     attributes?: array<string, Phrase|string|int|bool|null>
     * } $head
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- A renderer called from templates, like EditorRow::render().
    public static function render(Template $block, array $head): string
    {
        return Partial::render(
            $block,
            'Hyva_AdminCompatibility::ui/dialog-header.phtml',
            'hyvaAdminDialogHeader',
            $head
        );
    }
}
