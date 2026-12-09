<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Report\SalesReport;
use Hyva\AdminCompatibility\Model\Report\SalesReportRoutes;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Backend\App\Action;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Message\ManagerInterface;

class SalesReportFilters
{
    public function __construct(
        private readonly ResolverInterface $locale,
        private readonly ManagerInterface $messages,
        private readonly SalesReportRoutes $routes,
        private readonly CurrentTheme $currentTheme
    ) {
    }

    public function beforeDispatch(Action $subject, RequestInterface $request): void
    {
        if (!$request instanceof Http || !$request->isGet() || !$this->currentTheme->isSwitchedOn()
            || !$this->routes->supports($request->getFullActionName())
            || $request->getParam('report') === null
        ) {
            return;
        }

        $period = $this->routes->periodExportAction($request->getFullActionName()) !== null;
        $storeParam = $period ? 'store' : 'store_ids';
        $filter = $this->filter($request->getParam('report'), $period);
        $scope = $request->getParam('report_scope', '');
        if ($filter === null || !is_string($scope)
            || ($scope !== '' && !preg_match('/\A(website|group|' . $storeParam . '):([1-9]\d{0,9})\z/', $scope, $selected))
        ) {
            $this->messages->addErrorMessage(__('Choose a valid report date range and scope.'));
            return;
        }

        $request->setParam('filter', base64_encode(http_build_query($filter, '', '&', PHP_QUERY_RFC3986)));
        if (!empty($selected)) {
            $request->setParam($selected[1], $selected[2]);
        }
    }

    private function filter(mixed $filter, bool $period): ?array
    {
        if (!is_array($filter) || array_diff_key($filter, SalesReport::FIELD_TYPES)) {
            return null;
        }
        foreach (['report_type', 'period_type', 'show_order_statuses', 'show_empty_rows', 'show_actual_columns', 'price_rule_type'] as $name) {
            if (array_key_exists($name, $filter)
                && (!is_string($filter[$name]) || !preg_match('/\A[\w-]{1,64}\z/', $filter[$name]))
            ) {
                return null;
            }
        }
        if (!in_array($filter['period_type'] ?? null, ['day', 'month', 'year'], true)) {
            return null;
        }
        $statuses = $filter['order_statuses'] ?? [];
        if (!is_array($statuses) || count($statuses) > 150
            || array_filter($statuses, static fn (mixed $value): bool =>
                !is_string($value) || !preg_match('/\A[\w-]{1,64}\z/', $value))
        ) {
            return null;
        }
        if (($filter['show_order_statuses'] ?? '') === '1' && $statuses) {
            $filter['order_statuses'] = array_values($statuses);
        } else {
            unset($filter['order_statuses']);
        }
        $rules = $filter['rules_list'] ?? [];
        if (!is_array($rules) || array_filter($rules, static fn (mixed $value): bool =>
            !is_string($value) || !ctype_digit($value))
        ) {
            return null;
        }
        if (($filter['price_rule_type'] ?? '') === '1' && $rules) {
            $filter['rules_list'] = array_values($rules);
        } else {
            unset($filter['rules_list']);
        }
        foreach (['from', 'to'] as $name) {
            $value = $filter[$name] ?? null;
            if (!is_string($value) || !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value)) {
                return null;
            }
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));
            if (!$date || $date->format('Y-m-d') !== $value) {
                return null;
            }
            $dates[$name] = $date;
        }
        if ($dates['from'] > $dates['to']) {
            return null;
        }
        $formatter = new \IntlDateFormatter($this->locale->getLocale(), \IntlDateFormatter::SHORT, \IntlDateFormatter::NONE, 'UTC');
        $formatter->setPattern(preg_replace('/(?<!y)y{1,2}(?!y)/', 'yyyy', $formatter->getPattern()));
        foreach ($dates as $name => $date) {
            $filter[$name] = $formatter->format($date);
        }

        if ($period) {
            return [
                'report_period' => $filter['period_type'],
                'report_from' => $filter['from'],
                'report_to' => $filter['to'],
            ];
        }

        return $filter;
    }
}
