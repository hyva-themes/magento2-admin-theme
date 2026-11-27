<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Controller\Adminhtml\Tracking;

use Hyva\AdminCompatibility\Model\Sales\TrackingDetails;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Registry;
use Magento\Framework\View\LayoutFactory;
use Magento\Shipping\Block\Tracking\Popup;

class Details extends Action implements HttpGetActionInterface
{
    public function __construct(
        Context $context,
        private readonly TrackingDetails $tracking,
        private readonly LayoutFactory $layouts,
        private readonly Registry $registry
    ) {
        parent::__construct($context);
    }

    protected function _isAllowed(): bool
    {
        return $this->tracking->prepare($this->getRequest());
    }

    public function execute(): Raw
    {
        /** @var Raw $response */
        $response = $this->resultFactory->create(ResultFactory::TYPE_RAW);
        $response->setHeader('Cache-Control', 'private, no-store', true);
        $request = $this->getRequest();
        if (!$request instanceof Http || $request->getHeader(TrackingDetails::HEADER) !== 'fragment') {
            return $response->setHttpResponseCode(404);
        }
        $details = $this->tracking->getDetails($request);
        if ($details === null) {
            return $response->setHttpResponseCode(404);
        }
        $layout = $this->layouts->create(['cacheable' => false]);
        $block = $layout->createBlock(Popup::class, 'hyva.admin.tracking.details', ['data' => [
            'template' => 'Hyva_AdminCompatibility::order/tracking-details.phtml',
            'groups' => $details['groups'],
        ]]);

        $key = 'current_shipping_info';
        $previous = $this->registry->registry($key);
        $this->registry->unregister($key);
        $this->registry->register($key, $details['info']);
        try {
            $html = $block->toHtml();
        } finally {
            $this->registry->unregister($key);
            if ($previous !== null) {
                $this->registry->register($key, $previous);
            }
        }

        return $response->setHeader('Content-Type', 'text/html; charset=UTF-8', true)
            ->setHeader(TrackingDetails::HEADER, 'fragment', true)->setContents($html);
    }
}
