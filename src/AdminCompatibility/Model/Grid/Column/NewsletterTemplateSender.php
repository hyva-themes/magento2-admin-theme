<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Hyva\AdminFoundation\Model\StockClass;
use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Framework\DataObject;
use Magento\Newsletter\Block\Adminhtml\Template\Grid\Renderer\Sender;

class NewsletterTemplateSender implements LegacyRendererInterface
{
    public function supports(Column $column): bool
    {
        return StockClass::is($column->getRenderer(), Sender::class);
    }

    public function getCell(): string
    {
        return 'text';
    }

    public function value(Column $column, DataObject $item): string
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode Magento markup before rendering it as plain text.
        return html_entity_decode((string) $column->getRenderer()->render($item), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
