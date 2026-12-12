<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Hyva\AdminCompatibility\Model\Grid\PreparedHtml;
use Hyva\AdminFoundation\Model\StockClass;
use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Framework\DataObject;

/**
 * The before and after values of an Adobe Commerce action log change: the original renderer's field list, with its
 * description list markup turned into the blocks a prepared HTML cell accepts. The renderer escapes every value, so
 * the list tags it writes are the only markup in its output.
 */
class LoggingChange implements LegacyRendererInterface
{
    private const RENDERER = \Magento\Logging\Block\Adminhtml\Details\Renderer\Diff::class;
    private const LIST_MARKUP = [
        '<dl class="list-parameters">' => '<div>',
        '</dl>' => '</div>',
        '<dt class="parameter">' => '<div><strong>',
        '</dt>' => '</strong></div>',
        '<dd class="value">' => '<div>',
        '</dd>' => '</div>',
    ];

    public function __construct(private readonly PreparedHtml $html)
    {
    }

    public function supports(Column $column): bool
    {
        return StockClass::is($column->getRenderer(), self::RENDERER);
    }

    public function getCell(): string
    {
        return 'html';
    }

    public function value(Column $column, DataObject $item): ?array
    {
        return $this->html->normalise(strtr((string) $column->getRenderer()->render($item), self::LIST_MARKUP));
    }
}
