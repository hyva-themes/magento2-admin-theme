<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Hyva\AdminCompatibility\Model\Grid\PreparedHtml;
use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Backend\Block\Widget\Grid\Column\Renderer;
use Magento\Framework\DataObject;

/**
 * Shows the cell Magento's own column renderer prepares when that cell is presentation only.
 *
 * Each cell must reduce to text, line breaks, emphasis and plain links (see PreparedHtml). A cell with any other
 * markup, such as a form control or a script hook, keeps the original grid. Renderers that always draw controls are
 * not offered at all.
 */
class PreparedHtmlColumn implements LegacyRendererInterface
{
    private const CONTROLS = [
        Renderer\Action::class,
        Renderer\Button::class,
        Renderer\Checkbox::class,
        Renderer\DraggableHandle::class,
        Renderer\Input::class,
        Renderer\Massaction::class,
        Renderer\Radio::class,
        Renderer\Select::class,
    ];

    public function __construct(private readonly PreparedHtml $html)
    {
    }

    public function supports(Column $column): bool
    {
        $renderer = $column->getRenderer();
        if (!$renderer instanceof Renderer\AbstractRenderer || $column->getEditable()) {
            return false;
        }
        foreach (self::CONTROLS as $control) {
            if ($renderer instanceof $control) {
                return false;
            }
        }

        return true;
    }

    public function getCell(): string
    {
        return 'html';
    }

    public function value(Column $column, DataObject $item): ?array
    {
        return $this->html->normalise($column->getRenderer()->render($item));
    }
}
