<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Registry;
use Magento\Sales\Block\Adminhtml\Order\View\Tab\History;
use Magento\Sales\Controller\Adminhtml\Order\CommentsHistory;
use Magento\Sales\Controller\Adminhtml\Order\View;

class OrderHistoryFragment
{
    public const FLAG = 'hyva_admin_history';
    public const STOCK_TEMPLATE = 'Magento_Sales::order/view/tab/history.phtml';

    public function __construct(
        private readonly Http $request,
        private readonly AuthorizationInterface $authorization,
        private readonly RawFactory $raw,
        private readonly Registry $registry
    ) {
    }

    public function aroundExecute(CommentsHistory $action, callable $proceed): mixed
    {
        if (!$this->isFragment()) {
            return $proceed();
        }
        if (!$this->authorization->isAllowed(View::ADMIN_RESOURCE)) {
            return $this->raw->create()->setHttpResponseCode(403)
                ->setHeader('Cache-Control', 'private, no-store', true)->setContents('');
        }

        $result = $proceed();
        if ($result instanceof Raw) {
            $result->setHeader('Cache-Control', 'private, no-store', true);
            if (!$this->registry->registry('current_order')) {
                $result->setHttpResponseCode(404)->setContents('');
            }
        }

        return $result;
    }

    public function aroundToHtml(History $block, callable $proceed): string
    {
        if (!$this->isFragment()) {
            return $proceed();
        }
        if (!$block->getOrder()) {
            return '';
        }
        if ($block->getTemplate() === self::STOCK_TEMPLATE) {
            $block->setTemplate('Hyva_AdminCompatibility::order/comments-history.phtml');
        }

        return $proceed();
    }

    private function isFragment(): bool
    {
        return $this->request->isGet() && strtolower($this->request->getFullActionName()) === 'sales_order_commentshistory'
            && $this->request->getQuery(self::FLAG) === '1';
    }
}
