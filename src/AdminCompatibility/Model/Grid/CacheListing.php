<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Hyva\AdminFoundation\Model\StockClass;
use Magento\Backend\Block\Cache;
use Magento\Backend\Block\Cache\Additional;
use Magento\Backend\Block\Cache\Permissions;
use Magento\Backend\Block\Widget\Grid;

class CacheListing extends LegacyListing
{
    protected function supportsLayout(LegacyLayout $layout, Grid $grid): bool
    {
        $container = $grid->getParentBlock();
        $additional = $layout->getBlock('cache.additional');
        $blocks = $layout->getChildNames('content');

        return parent::supportsLayout($layout, $grid)
            && $container instanceof Cache
            && StockClass::is($container, Cache::class)
            && $additional instanceof Additional
            && StockClass::is($additional, Additional::class)
            && $additional->getTemplate() === 'Magento_Backend::system/cache/additional.phtml'
            && $additional->getData('permissions') instanceof Permissions
            && !$layout->getChildNames('cache.additional')
            && !array_diff($layout->getChildNames('page.main.actions'), ['page.actions.toolbar', 'session.expiry.modal'])
            && !array_diff($blocks, [$container->getNameInLayout(), 'cache.additional']);
    }
}
