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

class StatusPill
{
    /**
     * Render a status pill with its label and tone.
     *
     * @param Template $block
     * @param Phrase|string|null $label
     * @param string $tone
     * @param string $classes
     * @param array<string,Phrase|string|null> $data
     * @return string
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Preserve the renderer API used by compatibility templates.
    public static function render(
        Template $block,
        Phrase|string|null $label,
        string $tone,
        string $classes = '',
        array $data = []
    ): string {
        return Partial::render(
            $block,
            'Hyva_AdminCompatibility::ui/status-pill.phtml',
            'hyvaAdminStatusPill',
            ['label' => $label, 'tone' => $tone, 'classes' => $classes, 'data' => $data]
        );
    }
}
