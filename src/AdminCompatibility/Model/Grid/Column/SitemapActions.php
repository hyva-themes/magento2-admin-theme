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
use Magento\Sitemap\Block\Adminhtml\Grid\Renderer\Action;
use Magento\Sitemap\Model\Sitemap;

class SitemapActions implements LegacyRowLinkRendererInterface
{
    public function supports(Column $column): bool
    {
        return !$column->getIndex() && !$column->getFilter() && !$column->getSortable()
            && StockClass::is($column->getRenderer(), Action::class)
            && $column->getGrid()->getColumnSet()->getData('rowUrl') === [
                'path' => '*/*/edit',
                'extraParamsTemplate' => ['sitemap_id' => 'getId'],
            ];
    }

    public function getCell(): string
    {
        return 'actions';
    }

    public function value(Column $column, DataObject $item): ?array
    {
        if (!$item instanceof Sitemap || (int) $item->getId() < 1) {
            return null;
        }

        return [
            'edit' => [
                'href' => $column->getGrid()->getColumnSet()->getRowUrl($item),
                'label' => __('Edit'),
            ],
            'generate' => [
                'href' => $column->getUrl('adminhtml/sitemap/generate', ['sitemap_id' => (int) $item->getId()]),
                'label' => __('Generate'),
                'confirm' => [
                    'title' => __('Generate Sitemap'),
                    'message' => __('Generate the XML file for %1?', $item->getSitemapFilename()),
                ],
            ],
        ];
    }
}
