<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Framework\DataObject;
use Magento\Indexer\Block\Backend\Grid\Column\Renderer;

class IndexerStatus implements LegacyRendererInterface
{
    private const RENDERERS = [
        Renderer\Scheduled::class,
        Renderer\Status::class,
        Renderer\ScheduleStatus::class,
        Renderer\Updated::class,
    ];
    private const TONES = [
        'notice' => 'success',
        'minor' => 'info',
        'major' => 'warning',
        'critical' => 'danger',
    ];

    public function supports(Column $column): bool
    {
        $class = $column->getRenderer()::class;
        foreach (self::RENDERERS as $renderer) {
            if ($class === $renderer || $class === $renderer . '\\Interceptor') {
                return true;
            }
        }

        return false;
    }

    public function getCell(): string
    {
        return 'status';
    }

    public function value(Column $column, DataObject $item): array
    {
        $html = (string) $column->getRenderer()->render($item);
        preg_match('/\A<span class="grid-severity-(notice|minor|major|critical)">/', $html, $severity);

        return [
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode Magento markup before rendering it as plain text.
            'label' => html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5),
            'tone' => self::TONES[$severity[1] ?? ''] ?? null,
        ];
    }
}
