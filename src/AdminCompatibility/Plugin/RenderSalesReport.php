<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Grid\FragmentResponse;
use Hyva\AdminCompatibility\Model\Report\SalesReport;
use Hyva\AdminCompatibility\Model\Report\SalesReportRoutes;
use Hyva\AdminFoundation\ViewModel\OriginalPage;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Backend\Block\Widget\Grid\Container;
use Magento\Framework\App\Request\Http as Request;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Result\Page;
use Magento\Reports\Block\Adminhtml\Filter\Form;
use Magento\Reports\Block\Adminhtml\Grid as PeriodGrid;
use Magento\Reports\Block\Adminhtml\Grid\AbstractGrid;

class RenderSalesReport
{
    private const HEADER = 'X-Hyva-Admin-Report';
    private const STATISTICS_NOTICE = 'hyva_reports_statistics_notice';

    public function __construct(
        private readonly Request $request,
        private readonly SalesReport $report,
        private readonly OriginalPage $originalPage,
        private readonly FragmentResponse $fragments,
        private readonly SalesReportRoutes $routes
    ) {
    }

    public function aroundRenderResult(Page $page, callable $proceed, ResponseInterface $response): Page
    {
        $action = $this->request->getFullActionName();
        $containerName = $this->routes->container($action);
        if (!$response instanceof Response || $containerName === null) {
            return $proceed($response);
        }
        $layout = $page->getLayout();
        $container = $layout->getBlock($containerName);
        if (!$container instanceof Container || $container->getTemplate() !== 'Hyva_AdminCompatibility::report/sales.phtml') {
            return $proceed($response);
        }

        $grid = $container->getChildBlock('grid');
        $exportAction = $this->routes->periodExportAction($action);
        if ($exportAction !== null && $grid instanceof PeriodGrid) {
            [$fields, $result] = $this->report->periodReport($grid, $exportAction) ?? [null, null];
        } else {
            $filter = $container->getChildBlock('grid.filter.form');
            $fields = $filter instanceof Form ? $this->report->fields($filter) : null;
            $result = $fields !== null && $grid instanceof AbstractGrid ? $this->report->result($grid) : null;
        }
        if ($result === null) {
            $response->setRedirect($this->originalPage->getUrl());
            return $page;
        }

        $fragment = $this->fragments->isRequested(self::HEADER);
        if ($fragment || $exportAction === null) {
            $layout->initMessages();
        }
        if ($exportAction === null) {
            $result['statistics'] = $this->statistics($layout, $container);
        }
        if ($fragment) {
            foreach ($layout->getMessagesBlock()->getMessagesByType(MessageInterface::TYPE_ERROR) as $message) {
                $result['errors'][] = $message->getText();
            }
        }

        $container->setData('native_report_fields', $fields)
            ->setData('native_report_result', $result)
            ->setData('native_report_action', $action)
            ->setData('native_report_original', $this->originalPage->getUrl());
        foreach ($layout->getAllBlocks() as $block) {
            if ($block instanceof ToolbarButton && $block->getContext() === $container) {
                $layout->unsetElement($block->getNameInLayout());
            }
        }
        if ($fragment) {
            return $this->fragments->render($page, $response, $container->getNameInLayout(), self::HEADER);
        }

        return $proceed($response);
    }

    private function statistics(LayoutInterface $layout, Container $container): ?array
    {
        $url = $container->getUrl('reports/report_statistics');
        $refresh = $container->getUrl('reports/report_statistics/refreshRecent');
        $post = json_encode(['action' => $refresh, 'data' => ['code' => $this->request->getActionName()]], JSON_THROW_ON_ERROR);
        $stock = (string) __(
            'Last updated: %1. To refresh last day\'s <a href="%2">statistics</a>, '
            . 'click <a href="#2" data-post="%3">here</a>.',
            'HYVA_REPORT_TIMESTAMP',
            $url,
            str_replace('"', '&quot;', $post)
        );
        $pattern = str_replace('HYVA_REPORT_TIMESTAMP', '(?<updated>[^<]+)', preg_quote($stock, '~'));
        $statistics = null;
        foreach ($layout->getMessagesBlock()->getMessagesByType(MessageInterface::TYPE_NOTICE) as $message) {
            if (preg_match('~\A' . $pattern . '\z~u', $message->getText(), $match)) {
                $statistics = ['updated' => $match['updated'], 'url' => $url];
                $message->setIdentifier(self::STATISTICS_NOTICE);
            }
        }
        if ($statistics !== null) {
            $layout->getMessagesBlock()->getMessageCollection()->deleteMessageByIdentifier(self::STATISTICS_NOTICE);
        }

        return $statistics;
    }
}
