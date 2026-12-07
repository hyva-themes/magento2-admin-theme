<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Block;

use Magento\Backend\Block\Page\Header;
use Magento\Backend\Controller\Adminhtml\Dashboard;

/**
 * The admin page-not-found content. Magento's noroute controller sets no title, so the block names the page
 * before the head renders ("Page not found / Magento Admin"), which also gives the shell its heading.
 */
class NotFound extends Header
{
    protected function _prepareLayout()
    {
        $this->pageConfig->getTitle()->prepend(__('Page not found'));
        return parent::_prepareLayout();
    }

    /**
     * The same destination as the shell's brand link (brand.phtml): its home route, else the Dashboard when
     * allowed, else Magento's configured startup page.
     */
    public function getStartUrl(): string
    {
        $brand = $this->getLayout()->getBlock('hyva.admin.brand');
        $route = $brand ? $brand->getData('home_route') : null;
        if (!$route && $this->getAuthorization()->isAllowed(Dashboard::ADMIN_RESOURCE)) {
            $route = 'adminhtml/dashboard/index';
        }

        return $route ? $this->getUrl($route) : (string) $this->getHomeLink();
    }

    public function hasQuickSearch(): bool
    {
        // Hyva_AdminImprovements is optional: offer search only when its palette is on the page.
        return (bool) $this->getLayout()->getBlock('hyva.admin.quick.search');
    }
}
