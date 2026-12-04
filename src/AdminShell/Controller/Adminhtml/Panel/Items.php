<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Controller\Adminhtml\Panel;

use Hyva\AdminShell\ViewModel\Attention;
use Magento\Backend\App\Action;
use Magento\Backend\Block\Template;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

/**
 * The Needs attention items, rendered again after an action asked the panel to refresh.
 */
class Items extends Action implements HttpGetActionInterface
{
    public function __construct(
        Action\Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly Attention $attention
    ) {
        parent::__construct($context);
    }

    protected function _isAllowed(): bool
    {
        return $this->_auth->isLoggedIn();
    }

    public function execute(): Json
    {
        $block = $this->_view->getLayout()->createBlock(Template::class, 'hyva.admin.attention.items', [
            'data' => ['template' => 'Hyva_AdminShell::admin/attention/items.phtml', 'attention' => $this->attention],
        ]);
        return $this->jsonFactory->create()
            ->setHeader('Cache-Control', 'private, no-store', true)
            ->setData([
                'html' => $block->toHtml(),
                'count' => count($this->attention->getItems()),
                'urgent' => $this->attention->countUrgent(),
            ]);
    }
}
