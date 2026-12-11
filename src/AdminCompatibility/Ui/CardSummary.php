<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

use Magento\Framework\View\Element\Template;

/**
 * A card's fields folded behind one line that says what they hold ("None planned. Plan one", or the planned range
 * with Change): for settings that are usually empty, such as a scheduled design update. The fields stay in the form,
 * so what is posted does not change; the action shows them (ui-fields.js), and they show by themselves when one of
 * them is invalid. With `open` they show from the start.
 *
 * ROOT > TEXT + ACTION, then BODY (the fields). Print it with render(); see docs/ui-components.md.
 */
class CardSummary
{
    public const ROOT = 'flex min-w-0 flex-wrap items-baseline gap-x-2 gap-y-1 text-body text-secondary';

    public const TEXT = 'm-0 min-w-0';

    /** The action, a quiet link-like button after the text. */
    public const ACTION = 'cursor-pointer rounded-control border-0 bg-transparent p-0 text-body font-medium text-accent-strong'
        . ' underline underline-offset-2 hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2'
        . ' focus-visible:outline-focus';

    public const BODY = 'grid min-w-0 gap-4';

    /**
     * The summary line and the fields under it.
     *
     * @param Template $block any template block
     * @param array{id: string, text: string, action: string, actionLabel?: string, body: string, open?: bool} $summary
     *     `body` is the fields' HTML; `actionLabel` an accessible name when the action's words need more context
     * @return string
     */
    public static function render(Template $block, array $summary): string
    {
        $block->assign('hyvaAdminCardSummary', $summary);
        try {
            return $block->fetchView($block->getTemplateFile('Hyva_AdminCompatibility::ui/card-summary.phtml'));
        } finally {
            $block->assign('hyvaAdminCardSummary', null);
        }
    }
}
