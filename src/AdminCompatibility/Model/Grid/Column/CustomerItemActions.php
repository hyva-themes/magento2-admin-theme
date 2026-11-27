<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Hyva\AdminCompatibility\Model\Customer\Activity;
use Hyva\AdminCompatibility\Model\Customer\ItemConfiguration;
use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Customer\Block\Adminhtml\Edit\Tab\Cart;
use Magento\Customer\Block\Adminhtml\Grid\Renderer\Multiaction;
use Magento\Customer\Controller\RegistryConstants;
use Magento\Framework\DataObject;
use Magento\Framework\Registry;
use Magento\Quote\Model\Quote\Item as QuoteItem;
use Magento\Wishlist\Model\Item as WishlistItem;

class CustomerItemActions implements LegacyRowLinkRendererInterface
{
    public function __construct(
        private readonly Registry $registry,
        private readonly ItemConfiguration $configuration
    ) {
    }

    public function supports(Column $column): bool
    {
        $grid = $column->getGrid();
        $cart = $grid instanceof Cart;
        $actions = array_values((array) $column->getActions());
        return in_array($column->getRenderer()::class, [Multiaction::class, Multiaction::class . '\\Interceptor'], true)
            && ($cart || $grid->getNameInLayout() === 'customer.wishlist.edit.tab')
            && $column->getIndex() === ($cart ? 'quote_item_id' : 'wishlist_item_id')
            && !$column->getFilter() && !$column->getSortable() && count($actions) === 2
            && ($actions[0]['process'] ?? '') === 'configurable'
            && ($actions[1]['onclick'] ?? '') === ($cart
                ? 'return ' . $grid->getJsObjectName() . 'cartControl.removeItem($item_id);'
                : 'return wishlistControl.removeItem($wishlist_item_id);');
    }

    public function getCell(): string
    {
        return 'actions';
    }

    public function value(Column $column, DataObject $item): ?array
    {
        $grid = $column->getGrid();
        $cart = $grid instanceof Cart;
        $id = (int) $this->registry->registry(RegistryConstants::CURRENT_CUSTOMER_ID);
        if (($cart ? !$item instanceof QuoteItem : !$item instanceof WishlistItem)
            || $id <= 0 || (int) $item->getId() <= 0
        ) {
            return null;
        }
        $params = ['id' => $id];
        if ($cart) {
            $params['website_id'] = (int) $grid->getWebsiteId();
        }
        $product = $item->getProduct();
        $itemName = (string) $product->getName();
        $actions = array_values($column->getActions());
        $view = $cart ? 'cart' : 'wishlist';
        $query = ItemConfiguration::gridQuery($column->getRequest());
        $configure = $this->configuration->candidate($view, $product) ? [
            'configure' => [
                'href' => $column->getUrl('customer/index/edit', $params + [
                    Activity::VIEW => $view, ItemConfiguration::ITEM => (int) $item->getId(),
                    '_query' => $query,
                ]),
                'label' => $actions[0]['caption'],
            ],
        ] : [];

        return [
            'edit' => [
                'href' => $cart ? $grid->getRowUrl($item) : $grid->getColumnSet()->getRowUrl($item),
                'label' => __('Edit'),
                'ariaLabel' => __('Edit %1', $itemName),
            ],
        ] + $configure + [
            'remove' => [
                'href' => $column->getUrl($cart ? 'customer/index/cart' : 'customer/index/wishlist', $params + ['_query' => $query]),
                'label' => $actions[1]['caption'],
                'post' => true,
                'data' => [Activity::REMOVE => '1', 'delete' => (string) $item->getId()],
                'confirm' => [
                    'title' => __('Remove Item'),
                    'message' => __('Remove %1?', $itemName),
                ],
            ],
        ];
    }
}
