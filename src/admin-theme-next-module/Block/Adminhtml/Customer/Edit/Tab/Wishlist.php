<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Block\Adminhtml\Customer\Edit\Tab;

use Magento\Backend\Block\Widget\Grid\Extended;
use Magento\Wishlist\Model\ResourceModel\Item\Collection\Grid as WishlistItemGridCollection;
use Magento\Wishlist\Model\ResourceModel\Item\Collection\GridFactory as WishlistItemGridCollectionFactory;

/**
 * Customer-edit Wish List tab block.
 *
 * Vendor's `customer_form` declares `wishlist_content` as an htmlContent stub
 * pointing at `Magento\Wishlist\Block\Adminhtml\WishlistTab` (a TabWrapper that
 * AJAX-loads `customer/index/wishlist`). The dispatched grid is configured
 * inline in `customer_index_wishlist.xml` as a `Magento\Backend\Block\Widget\Grid`
 * with no concrete subclass — so for inline rendering inside the Tailwind
 * customer-edit form, we ship our own `Grid` subclass that injects the
 * `Wishlist\Item\Collection\Grid` data source. Customer scope is applied by
 * `_initSelect()` on that collection via `addCustomerIdFilter()` reading from
 * the core registry's `current_customer_id`, which `TabOverrideRenderer`
 * seeds from the request `id` before instantiating us.
 *
 * Tailwind override iterates `getCollection()` (mirrors orders.phtml /
 * cart.phtml convention). Pagination/sort/filter/store-locale picker deferred
 * until a generic Tailwind grid wrapper exists for legacy `Widget\Grid` blocks
 * (matches the Orders precedent).
 */
class Wishlist extends Extended
{
    public function __construct(
        \Magento\Backend\Block\Template\Context $context,
        \Magento\Backend\Helper\Data $backendHelper,
        private readonly WishlistItemGridCollectionFactory $collectionFactory,
        array $data = []
    ) {
        parent::__construct($context, $backendHelper, $data);
    }

    protected function _construct()
    {
        parent::_construct();
        $this->setId('customer_wishlist_grid');
        $this->setUseAjax(false);
    }

    protected function _prepareCollection()
    {
        /** @var WishlistItemGridCollection $collection */
        $collection = $this->collectionFactory->create();
        $this->setCollection($collection);

        return parent::_prepareCollection();
    }

    /**
     * Tailwind override is responsible for rendering — we only need the
     * collection. Skip the legacy `Widget\Grid` toolbar wiring (column-set
     * sortable/renderer/filter setup, reset/search buttons) so this block
     * works without a `grid.columnSet` child layout block.
     */
    protected function _prepareGrid()
    {
        $this->_prepareCollection();
    }
}
