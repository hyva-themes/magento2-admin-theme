<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Backend\Block\Widget\Grid;
use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Sitemap\Block\Adminhtml\Grid\Renderer\Link;
use Magento\Sitemap\Block\Adminhtml\Sitemap;

class SitemapGrid extends LegacyListing
{
    protected function supportsLayout(LegacyLayout $layout, Grid $grid): bool
    {
        $container = $layout->getBlock('adminhtml.sitemap.container');
        $link = $grid->getColumnSet() ? $grid->getColumn('link') : null;
        if (!$container instanceof Sitemap
            || !in_array($container::class, [Sitemap::class, Sitemap::class . '\\Interceptor'], true)
            || $container->getTemplate() !== 'Magento_Backend::widget/grid/container.phtml'
            || $layout->getChildNames('content') !== [$container->getNameInLayout()]
            || !$link instanceof Column || $link->getIndex() || $link->getFilterIndex()
            || $link->getFilterConditionCallback() || $link->getData('filter')
            || !in_array($link->getRenderer()::class, [Link::class, Link::class . '\\Interceptor'], true)
            || !parent::supportsLayout($layout, $grid)
        ) {
            return false;
        }

        // The public URL is derived from the store URL and has no collection field.
        $link->setData('filter', false)->setSortable(false);

        return true;
    }
}
