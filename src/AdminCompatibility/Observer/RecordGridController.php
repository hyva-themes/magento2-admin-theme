<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Observer;

use Hyva\AdminCompatibility\Model\Grid\DiscoveredListing;
use Magento\Backend\App\AbstractAction;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

class RecordGridController implements ObserverInterface
{
    public function __construct(private readonly DiscoveredListing $listing)
    {
    }

    public function execute(Observer $observer): void
    {
        $request = $observer->getData('request');
        $controller = $observer->getData('controller_action');
        if (!$request instanceof Http) {
            return;
        }

        $resource = $controller instanceof AbstractAction ? $controller::ADMIN_RESOURCE : null;
        $this->listing->recordController(
            $controller instanceof AbstractAction ? strtolower($request->getFullActionName()) : '',
            $resource !== AbstractAction::ADMIN_RESOURCE && is_string($resource) && $resource !== '' ? $resource : null
        );
    }
}
