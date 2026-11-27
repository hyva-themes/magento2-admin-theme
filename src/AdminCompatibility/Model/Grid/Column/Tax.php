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
use Magento\Tax\Block\Adminhtml\Rate\Grid\Renderer\Data;
use Magento\Tax\Block\Grid\Renderer\Codes;
use Magento\TaxImportExport\Block\Adminhtml\Rate\Grid\Renderer\Country;

class Tax implements LegacyRendererInterface
{
    public function supports(Column $column): bool
    {
        $class = $column->getRenderer()::class;
        foreach ([Data::class, Codes::class, Country::class] as $renderer) {
            if ($class === $renderer || $class === $renderer . '\\Interceptor') {
                return true;
            }
        }

        return false;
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
