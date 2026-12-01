<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Model\QuickSearch\Provider;

use Generator;
use Hyva\AdminImprovements\Api\QuickSearch\SearchContext;
use Hyva\AdminImprovements\Api\QuickSearch\SearchProviderInterface;
use Hyva\AdminImprovements\Api\QuickSearch\SearchResult;
use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Model\Product\Type;
use Magento\Catalog\Model\ProductFactory;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Module\Manager;

class WorkflowActions implements SearchProviderInterface
{
    private const ADD_PRODUCT = 'catalog/product/new';

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $backendUrl,
        private readonly ProductFactory $products,
        private readonly Manager $modules
    ) {
    }

    public function getCategory(): string
    {
        return 'actions';
    }

    public function getLabel(): string
    {
        return (string) __('Actions');
    }

    public function isAllowed(): bool
    {
        return $this->allowedWorkflows()->valid();
    }

    public function search(SearchContext $context): array
    {
        $query = mb_strtolower($context->query);
        if (mb_strlen($query) === 1) {
            return [];
        }

        $ranked = [3 => [], 2 => [], 1 => []];
        foreach ($this->allowedWorkflows() as [$route, $title, $section, $aliases]) {
            if ($context->pinIds && !in_array($route, $context->pinIds, true)) {
                continue;
            }
            $rank = 0;
            foreach ([$title, ...$aliases] as $label) {
                $label = mb_strtolower((string) $label);
                $rank = max($rank, match (true) {
                    $query === '' || $label === $query => 3,
                    str_starts_with($label, $query) => 2,
                    str_contains($label, $query) => 1,
                    default => 0,
                });
            }
            if ($rank > 0) {
                $ranked[$rank][] = [$route, $title, $section];
            }
        }

        $results = [];
        foreach (array_slice(array_merge(...$ranked), 0, $context->limit) as [$route, $title, $section]) {
            $params = $route === self::ADD_PRODUCT
                ? ['set' => $this->products->create()->getDefaultAttributeSetId(), 'type' => Type::DEFAULT_TYPE]
                : [];
            $results[] = SearchResult::link(
                (string) $title,
                $this->backendUrl->getUrl($route, $params),
                [(string) $section],
                (string) __('Go to'),
                $route
            );
        }

        return $results;
    }

    private function allowedWorkflows(): Generator
    {
        foreach ($this->workflows() as [$route, $title, $section, $resources, $aliases]) {
            foreach ($resources as $resource) {
                if (!$this->authorization->isAllowed($resource)) {
                    continue 2;
                }
            }
            yield [$route, $title, $section, $aliases];
        }
    }

    private function workflows(): Generator
    {
        yield [
            'sales/order_create/start', __('Create Order'), __('Sales'),
            ['Magento_Sales::create', 'Magento_Sales::actions'], [__('New Order'), __('Create New Order')],
        ];
        yield [
            'customer/index/new', __('Create Customer'), __('Customers'),
            ['Magento_Customer::manage'], [__('Add Customer'), __('New Customer')],
        ];
        yield [
            self::ADD_PRODUCT, __('Add Simple Product'), __('Catalog'),
            ['Magento_Catalog::products'], [__('Add Product'), __('New Product'), __('Create Product')],
        ];
        yield [
            'cms/page/new', __('Create CMS Page'), __('Content'),
            ['Magento_Cms::save'], [__('Add Page'), __('New Page'), __('Create Page')],
        ];
        yield [
            'cms/block/new', __('Create CMS Block'), __('Content'),
            ['Magento_Cms::block'], [__('Add Block'), __('New Block'), __('Create Block')],
        ];
        if ($this->modules->isEnabled('Magento_SalesRule')) {
            yield [
                'sales_rule/promo_quote/new', __('Create Cart Price Rule'), __('Marketing'),
                ['Magento_SalesRule::quote'], [__('New Cart Price Rule'), __('Create Coupon'), __('New Promotion')],
            ];
        }
        if ($this->modules->isEnabled('Magento_Indexer')) {
            yield [
                'indexer/indexer/list', __('Index Management'), __('System'),
                ['Magento_Indexer::index'], [__('Reindex'), __('Indexers')],
            ];
        }
    }
}
