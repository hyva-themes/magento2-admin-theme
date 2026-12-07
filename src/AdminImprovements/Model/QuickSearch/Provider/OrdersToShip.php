<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Model\QuickSearch\Provider;

use Hyva\AdminImprovements\Api\QuickSearch\SearchContext;
use Hyva\AdminImprovements\Api\QuickSearch\SearchProviderInterface;
use Hyva\AdminImprovements\Api\QuickSearch\SearchResult;
use Hyva\AdminImprovements\Plugin\OrderGridShippingFilter;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Sales\Controller\Adminhtml\Order\Index;

class OrdersToShip implements SearchProviderInterface
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $urls
    ) {
    }

    public function getCategory(): string
    {
        return 'orders';
    }

    public function getLabel(): string
    {
        return (string) __('Orders');
    }

    public function isAllowed(): bool
    {
        return $this->authorization->isAllowed(Index::ADMIN_RESOURCE);
    }

    public function search(SearchContext $context): array
    {
        $title = (string) __('Orders to ship');
        if (mb_stripos($title, $context->query) === false
            && mb_stripos((string) __('Unshipped orders'), $context->query) === false
        ) {
            return [];
        }

        $filters = [OrderGridShippingFilter::FIELD => '1'];
        if ($context->storeId !== null) {
            $filters['store_id'] = (string) $context->storeId;
        }
        $url = $this->urls->getUrl('sales/order/index', ['_query' => ['filters' => $filters]]);

        return [SearchResult::link($title, $url, [(string) __('Processing orders with items left to ship')], (string) __('Go to'), 'orders_to_ship')];
    }
}
