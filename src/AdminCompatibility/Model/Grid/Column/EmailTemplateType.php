<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Backend\Block\Widget\Grid\Column\Filter\AbstractFilter;
use Magento\Email\Block\Adminhtml\Template\Grid\Filter\Type as TypeFilter;
use Magento\Email\Block\Adminhtml\Template\Grid\Renderer\Type as TypeRenderer;
use Magento\Framework\App\TemplateTypesInterface;
use Magento\Framework\DataObject;

class EmailTemplateType implements LegacySelectFilterInterface
{
    public function supports(Column $column): bool
    {
        return $column->getIndex() === 'template_type'
            && in_array($column->getRenderer()::class, [TypeRenderer::class, TypeRenderer::class . '\\Interceptor'], true);
    }

    public function getCell(): string
    {
        return 'text';
    }

    public function filterOptions(AbstractFilter $filter): ?array
    {
        if (!in_array($filter::class, [TypeFilter::class, TypeFilter::class . '\\Interceptor'], true)) {
            return null;
        }

        return [
            ['value' => (string) TemplateTypesInterface::TYPE_HTML, 'label' => (string) __('HTML')],
            ['value' => (string) TemplateTypesInterface::TYPE_TEXT, 'label' => (string) __('Text')],
        ];
    }

    public function value(Column $column, DataObject $item): string
    {
        return (string) $column->getRenderer()->render($item);
    }
}
