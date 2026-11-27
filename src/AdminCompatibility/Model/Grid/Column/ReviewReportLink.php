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
use Magento\Reports\Block\Adminhtml\Grid\Column\Renderer\Customer;
use Magento\Reports\Block\Adminhtml\Grid\Column\Renderer\Product;

class ReviewReportLink implements LegacyRowLinkRendererInterface
{
    public function supports(Column $column): bool
    {
        $link = $this->link($column);

        return $link && $column->getId() === 'action' && !$column->getFilter() && !(bool) $column->getSortable()
            && $column->getGrid()->getColumnSet()->getData('rowUrl') === [
                'path' => 'review/product',
                'extraParamsTemplate' => $link,
            ];
    }

    public function getCell(): string
    {
        return 'actions';
    }

    public function value(Column $column, DataObject $item): ?array
    {
        $link = $this->link($column);
        if (!$link) {
            return null;
        }
        $parameter = array_key_first($link);
        $id = $item->{$link[$parameter]}();
        if ($parameter === 'customerId' && !$id) {
            return [];
        }
        if ((!is_int($id) && !is_string($id)) || !ctype_digit((string) $id) || (int) $id < 1) {
            return null;
        }

        $actions = ['reviews' => [
            'href' => $column->getUrl('review/product/', [$parameter => (int) $id]),
            'label' => __('Show Reviews'),
        ]];
        if ($parameter === 'productId') {
            $actions['details'] = [
                'href' => $column->getUrl('reports/report_review/productDetail', ['id' => (int) $id]),
                'label' => __('Review Details'),
            ];
        }

        return $actions;
    }

    private function link(Column $column): array
    {
        return match ($column->getRenderer()::class) {
            Customer::class, Customer::class . '\\Interceptor' => ['customerId' => 'getCustomerId'],
            Product::class, Product::class . '\\Interceptor' => ['productId' => 'getId'],
            default => [],
        };
    }
}
