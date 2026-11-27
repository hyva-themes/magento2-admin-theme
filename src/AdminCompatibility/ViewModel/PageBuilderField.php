<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Hyva\AdminCompatibility\Controller\Adminhtml\PageBuilder\Templates;
use Hyva\AdminCompatibility\Model\Routing\CategoryFormPage;
use Hyva\AdminCompatibility\Model\Routing\CategoryFrame;
use Hyva\AdminCompatibility\Model\Routing\CmsFrame;
use Hyva\AdminCompatibility\Model\Routing\ProductFrame;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Controller\Adminhtml\Product\Search as ProductSearch;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\CatalogRule\Controller\Adminhtml\Promo\Widget\Chooser as ProductChooser;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\PageBuilder\Controller\Adminhtml\ContentType\Block\Metadata;
use Magento\PageBuilder\Controller\Adminhtml\Template\Save;

class PageBuilderField implements ArgumentInterface
{
    public function __construct(
        private readonly Registry $registry,
        private readonly UrlInterface $url,
        private readonly RequestInterface $request,
        private readonly AuthorizationInterface $authorization
    ) {
    }

    public function getUrl(string $scope): string
    {
        if (!preg_match('/\A[a-zA-Z0-9_]+\z/', $scope)) {
            return '';
        }
        $category = $this->registry->registry('current_category');
        $cms = CmsFrame::kind($this->request);
        if ($cms !== null && $scope === 'content') {
            $field = $cms . '_id';
            $id = $this->request->getParam($field);
            $destination = ['cms/' . $cms . '/edit', $id ? [$field => $id] : []];
            $frame = CmsFrame::PARAM;
        } elseif (in_array($this->request->getFullActionName(), [CategoryFormPage::EDIT_ACTION, CategoryFormPage::ADD_ACTION], true)
            && $category instanceof Category && $scope === 'description'
        ) {
            $destination = CategoryFrame::getRoute($category, $this->request);
            $frame = CategoryFrame::PARAM;
        } else {
            $product = $this->registry->registry('current_product');
            $destination = $product instanceof Product ? ProductFrame::getRoute($product) : null;
            $frame = ProductFrame::PARAM;
        }
        if ($destination === null) {
            return '';
        }

        [$route, $parameters] = $destination;
        return $this->url->getUrl($route, $parameters + [
            '_query' => [
                SelectTheme::LEGACY_PARAM => '1',
                $frame => '1',
                'hyva_admin_page_builder' => $scope,
            ],
        ]);
    }

    public function getTemplateSelectionUrl(): string
    {
        return $this->authorization->isAllowed(Templates::ADMIN_RESOURCE)
            && $this->authorization->isAllowed(Templates::LISTING_RESOURCE)
            ? $this->url->getUrl('hyva_admin_config/pageBuilder/templates') : '';
    }

    public function canSaveTemplate(): bool
    {
        return $this->authorization->isAllowed(Save::ADMIN_RESOURCE);
    }

    public function getBlockSelectionUrl(): string
    {
        return $this->authorization->isAllowed(Metadata::ADMIN_RESOURCE)
            ? $this->url->getUrl('mui/index/render', ['_query' => ['namespace' => 'pagebuilder_block_select_grid']]) : '';
    }

    public function canChooseSkus(): bool
    {
        return $this->authorization->isAllowed(ProductChooser::ADMIN_RESOURCE);
    }

    public function canChooseProductLink(): bool
    {
        return $this->authorization->isAllowed(ProductSearch::ADMIN_RESOURCE);
    }
}
