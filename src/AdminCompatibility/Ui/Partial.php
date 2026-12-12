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
 * Prints a shared `ui/*.phtml` partial with the given block: the render() helpers of CardSummary, ChoiceCards,
 * EditorRow and StatusPill use it. The partial reads its data from the template variable named here, which is
 * cleared again once it has rendered. A theme overrides the partial like any other template.
 */
class Partial
{
    /**
     * Render a template with one variable assigned for its duration.
     *
     * @param Template $block any template block; the partial renders with it as `$block`
     * @param string $template the template identifier, such as `Hyva_AdminCompatibility::ui/status-pill.phtml`
     * @param string $variable the name the partial reads its data from (`hyvaAdminStatusPill`)
     * @param mixed $data the partial's data
     * @return string
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- The renderers that call it are static template helpers.
    public static function render(Template $block, string $template, string $variable, mixed $data): string
    {
        $block->assign($variable, $data);
        try {
            return $block->fetchView($block->getTemplateFile($template));
        } finally {
            $block->assign($variable, null);
        }
    }
}
