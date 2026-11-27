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

final class StatusPill
{
    /** @param array<string, Phrase|string|null> $data */
    public static function render(
        Template $block,
        Phrase|string|null $label,
        string $tone,
        string $classes = '',
        array $data = []
    ): string {
        $block->assign('hyvaAdminStatusPill', ['label' => $label, 'tone' => $tone, 'classes' => $classes, 'data' => $data]);
        try {
            return $block->fetchView($block->getTemplateFile('Hyva_AdminCompatibility::ui/status-pill.phtml'));
        } finally {
            $block->assign('hyvaAdminStatusPill', null);
        }
    }
}
