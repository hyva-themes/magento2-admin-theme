<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

/**
 * A form section card, the same on every page: tinted, borderless, with its legend as the card's title.
 * The legend floats so it sits inside the padding like a heading instead of in the fieldset's border.
 */
class FormCard
{
    public const CARD = '@container m-0 min-w-0 rounded-panel border-0 bg-subtle px-4.5 pt-4 pb-4.5';
    public const LEGEND = 'float-start w-full p-0 pb-1 text-[.9375rem] font-semibold text-ink [&+*]:clear-both';
}
