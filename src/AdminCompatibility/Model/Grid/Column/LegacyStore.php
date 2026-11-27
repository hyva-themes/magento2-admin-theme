<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Backend\Block\Widget\Grid\Column\Renderer\Store as StoreRenderer;
use Magento\Framework\DataObject;
use Magento\Framework\Interception\InterceptorInterface;

class LegacyStore implements LegacyRendererInterface
{
    public function __construct(private readonly Store $text)
    {
    }

    public function supports(Column $column): bool
    {
        $renderer = $column->getRenderer();
        $class = $renderer instanceof InterceptorInterface ? get_parent_class($renderer) : $renderer::class;

        return $class === StoreRenderer::class;
    }

    public function getCell(): string
    {
        return 'text';
    }

    public function value(Column $column, DataObject $item): ?string
    {
        return $this->text->normalise($column->getRenderer()->render($item));
    }
}
