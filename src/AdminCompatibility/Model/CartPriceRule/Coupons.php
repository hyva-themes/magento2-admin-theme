<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\CartPriceRule;

use Hyva\AdminCompatibility\Model\Grid\LegacyGridInput;
use Hyva\AdminCompatibility\Model\Grid\ListingInput;
use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Url\EncoderInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\LayoutFactory;
use Magento\SalesRule\Helper\Coupon;
use Magento\SalesRule\Model\ResourceModel\Coupon\Collection;
use Magento\SalesRule\Model\ResourceModel\Coupon\CollectionFactory;
use Magento\SalesRule\Model\Rule;

class Coupons implements ArgumentInterface
{
    private const ROUTE = 'sales_rule/promo_quote/';
    private const PAGE_SIZE = 20;
    private const SORT = ['code', 'created_at', 'used', 'times_used'];
    private const FILTERS = [
        'code' => ['type' => 'text', 'column' => 'text'],
        'used' => ['type' => 'select', 'column' => 'options'],
        'created_at' => ['type' => 'dateRange', 'column' => 'datetime'],
        'times_used' => ['type' => 'textRange', 'column' => 'number'],
    ];

    public function __construct(
        private readonly CollectionFactory $coupons,
        private readonly Coupon $defaults,
        private readonly RequestInterface $request,
        private readonly UrlInterface $url,
        private readonly ListingInput $input,
        private readonly LegacyGridInput $legacyInput,
        private readonly LayoutFactory $layouts,
        private readonly EncoderInterface $encoder
    ) {
    }

    public function prepare(Rule $rule): array
    {
        $id = (int) $rule->getId();
        if (!$id || ((int) $rule->getCouponType() !== Rule::COUPON_TYPE_AUTO
            && ((int) $rule->getCouponType() !== Rule::COUPON_TYPE_SPECIFIC || !$rule->getUseAutoGeneration()))
        ) {
            return [];
        }

        $search = $this->read('coupon_code', '', 200);
        $sort = $this->read('coupon_sort', 'created_at');
        $direction = $this->read('coupon_direction', 'desc');
        $sort = in_array($sort, self::SORT, true) ? $sort : 'created_at';
        $direction = $direction === 'asc' ? 'asc' : 'desc';
        $filters = $this->input->read($this->request, [], self::FILTERS, false)['filters'] ?? [];
        if (!in_array($filters['used'] ?? null, ['0', '1'], true)) {
            unset($filters['used']);
        }
        unset($filters['code']);
        $native = $filters + ($search === '' ? [] : ['code' => $search]);
        $stock = $this->legacyInput->stockFilters($native, self::FILTERS);
        if ($stock === null) {
            unset($filters['created_at'], $native['created_at']);
            $stock = $native;
        }
        $list = $this->coupons->create()->addRuleToFilter($rule)->addGeneratedCouponsFilter();
        $this->applyFilters($list, $stock);
        $total = (int) $list->getSize();
        $pages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min($pages, max(1, (int) $this->read('coupon_page', '1')));
        $list->setOrder($sort === 'used' ? 'times_used' : $sort, $direction)->setOrder('coupon_id', $direction)
            ->setPageSize(self::PAGE_SIZE)->setCurPage($page);
        $params = ['id' => $id];
        $query = ['coupon_code' => $search, 'coupon_sort' => $sort, 'coupon_direction' => $direction,
            'coupon_page' => $page, 'filters' => $filters];
        $pageUrl = fn (array $overrides = []): string =>
            $this->url->getUrl(self::ROUTE . 'edit', $params + ['_query' => $overrides + $query]);
        $exportQuery = ['sort' => $sort, 'dir' => $direction];
        if ($stock) {
            $exportQuery['filter'] = $this->encoder->encode(http_build_query($stock, '', '&', PHP_QUERY_RFC3986));
        }
        return [
            'id' => $id,
            'items' => $list->getItems(),
            'search' => $search,
            'filters' => $filters,
            'sort' => $sort,
            'direction' => $direction,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'pageUrl' => $pageUrl,
            'generate' => $this->url->getUrl(self::ROUTE . 'generate', $params),
            'delete' => $this->url->getUrl(self::ROUTE . 'couponsMassDelete', $params),
            'csv' => $this->url->getUrl(self::ROUTE . 'exportCouponsCsv', $params + ['_query' => $exportQuery]),
            'xml' => $this->url->getUrl(self::ROUTE . 'exportCouponsXml', $params + ['_query' => $exportQuery]),
            'defaults' => [
                'length' => $this->defaults->getDefaultLength(),
                'format' => $this->defaults->getDefaultFormat(),
                'prefix' => $this->defaults->getDefaultPrefix(),
                'suffix' => $this->defaults->getDefaultSuffix(),
                'dash' => $this->defaults->getDefaultDashInterval(),
            ],
            'formats' => $this->defaults->getFormatsList(),
        ];
    }

    private function applyFilters(Collection $list, array $filters): void
    {
        if (!$filters) {
            return;
        }

        $layout = $this->layouts->create(['cacheable' => false]);
        foreach ($filters as $name => $value) {
            $column = $layout->createBlock(Column::class)->setType(self::FILTERS[$name]['column']);
            $filter = $column->getFilter();
            $filter->setValue($value);
            if ($name === 'used') {
                $list->addIsUsedFilterCallback($list, $column);
            } elseif ($condition = $filter->getCondition()) {
                $list->addFieldToFilter($name, $condition);
            }
        }
    }

    private function read(string $name, string $default, int $length = 24): string
    {
        $value = $this->request->getParam($name, $default);
        return is_string($value) && mb_strlen($value) <= $length ? trim($value) : $default;
    }
}
