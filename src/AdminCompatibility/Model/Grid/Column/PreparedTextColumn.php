<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Backend\Block\Widget\Grid\Column\Filter\Text as TextFilter;
use Magento\Backend\Block\Widget\Grid\Column\Renderer\Text as TextRenderer;
use Magento\Framework\DataObject;
use Magento\Framework\Phrase;

class PreparedTextColumn implements LegacyFrameRendererInterface, LegacyFilterCallbackInterface
{
    public function supports(Column $column): bool
    {
        $renderer = $column->getRenderer();
        $filter = $column->getFilter();
        $condition = $column->getFilterConditionCallback();

        return in_array($renderer::class, [TextRenderer::class, TextRenderer::class . '\\Interceptor'], true)
            && (!$filter || in_array($filter::class, [TextFilter::class, TextFilter::class . '\\Interceptor'], true))
            && !$column->getHtmlDecorators()
            && $this->isColumnCallback($column, $column->getFrameCallback())
            && (!$condition || $this->isColumnCallback($column, $condition));
    }

    public function getCell(): string
    {
        return 'text';
    }

    public function value(Column $column, DataObject $item): ?string
    {
        try {
            $value = $column->getRowField($item);
        } catch (\TypeError) {
            return null;
        }
        if ($value === null) {
            return '';
        }
        if (!is_scalar($value) && !$value instanceof Phrase) {
            return null;
        }
        $text = (string) $value;

        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode Magento markup before rendering it as plain text.
        return strip_tags($text) === $text ? html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8') : null;
    }

    private function isColumnCallback(Column $column, mixed $callback): bool
    {
        return is_array($callback) && ($callback[0] ?? null) === $column
            && is_string($callback[1] ?? null) && is_callable($callback);
    }
}
