<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Grid\FragmentResponse;
use Hyva\AdminCompatibility\Model\Report\DashboardPage;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\HttpInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\View\Result\Page;

class RenderDashboardSummary
{
    public function __construct(
        private readonly Http $request,
        private readonly FragmentResponse $fragments
    ) {
    }

    public function aroundRenderResult(Page $page, callable $proceed, ResponseInterface $response): Page
    {
        if (!$response instanceof HttpInterface || !DashboardPage::isSummaryRequest($this->request)) {
            return $proceed($response);
        }
        $block = $page->getLayout()->getBlock(DashboardPage::SUMMARY_BLOCK);
        $dashboard = $block ? $block->getData('view_model') : null;
        if (!$dashboard instanceof DashboardPage || empty($dashboard->getPrepared()['summaryFragment'])) {
            return $proceed($response);
        }

        return $this->fragments->render($page, $response, DashboardPage::SUMMARY_BLOCK, DashboardPage::SUMMARY_HEADER);
    }
}
