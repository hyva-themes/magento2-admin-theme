<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Observer;

use Hyva\AdminCompatibility\Model\Routing\CategoryFormPage;
use Hyva\AdminCompatibility\Model\Routing\CategoryFrame;
use Hyva\AdminCompatibility\Model\Routing\CmsFrame;
use Hyva\AdminCompatibility\Model\Routing\ProductFormPage;
use Hyva\AdminCompatibility\Model\Routing\ProductFrame;
use Hyva\AdminFoundation\Model\Layout\DeniedPage;
use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Model\Routing\RouteRegistry;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\View\DesignInterface;

class AddTranslatedLayout implements ObserverInterface
{
    /**
     * Wire the design, request and route registry that decide which translated layout handle a page gets.
     *
     * @param DesignInterface $design
     * @param ResetTheme $resetTheme
     * @param RequestInterface $request
     * @param RouteRegistry $registry
     * @param CurrentTheme $currentTheme
     * @param array<string,string> $handles Layout handles by full action name, ahead of the route registry.
     */
    public function __construct(
        private readonly DesignInterface $design,
        private readonly ResetTheme $resetTheme,
        private readonly RequestInterface $request,
        private readonly RouteRegistry $registry,
        private readonly CurrentTheme $currentTheme,
        private readonly array $handles = []
    ) {
    }

    /**
     * Add the layout handle that renders the page natively: a product, category or CMS frame, or the page's own handle.
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        // A denied page keeps the action's name, and the route was prepared before Magento checked its ACL.
        if (DeniedPage::is($observer->getData('layout')->getUpdate())) {
            return;
        }

        $action = strtolower((string) $observer->getData('full_action_name'));
        if (in_array($action, [ProductFormPage::EDIT_ACTION, ProductFormPage::CREATE_ACTION], true)
            && ProductFrame::isRequested($this->request) && $this->currentTheme->isSwitchedOn()
        ) {
            $observer->getData('layout')->getUpdate()->addHandle('hyva_admin_product_frame');
            return;
        }
        if (in_array($action, [CategoryFormPage::EDIT_ACTION, CategoryFormPage::ADD_ACTION], true)
            && in_array($this->request->getParam(CategoryFrame::PARAM), ['1', 1], true)
            && in_array($this->request->getParam(SelectTheme::LEGACY_PARAM), ['1', 1], true)
            && $this->request->getParam('hyva_admin_page_builder') === 'description'
        ) {
            $observer->getData('layout')->getUpdate()->addHandle('hyva_admin_page_builder_frame');
            return;
        }
        if (CmsFrame::kind($this->request) !== null && CmsFrame::isRequested($this->request)
            && in_array($this->request->getParam(SelectTheme::LEGACY_PARAM), ['1', 1], true)
            && $this->request->getParam('hyva_admin_page_builder') === 'content'
        ) {
            $observer->getData('layout')->getUpdate()->addHandle('hyva_admin_page_builder_frame');
            return;
        }

        // The native wizard's "New option" saved an attribute through Magento's popup save: the page Magento redirects
        // to hands the attribute back as data instead of calling the original product page's scripts.
        if ($action === 'catalog_product_addattribute' && $this->request->getParam('hyva_admin_variations') === '1'
            && $this->request->getParam('product_tab') === 'variations' && $this->currentTheme->isSwitchedOn()
        ) {
            $observer->getData('layout')->getUpdate()->addHandle('hyva_admin_variations_attribute_created');
            return;
        }

        $handle = $this->handles[$action] ?? $this->registry->layout($action);
        if ($handle && $this->resetTheme->matches($this->design->getDesignTheme(), SelectTheme::SHELL_THEME)) {
            $observer->getData('layout')->getUpdate()->addHandle($handle);
        }
    }
}
