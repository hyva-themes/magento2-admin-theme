<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model;

use Hyva\AdminFoundation\Model\Routing\RouteCapabilityInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;

/**
 * Magento's admin noroute action (an unknown admin URL) renders natively. The original controller still sends the
 * 404 status; hyva_adminhtml_noroute.xml supplies the content. Missing permissions go to the separate denied page.
 */
class NotFoundPage implements RouteCapabilityInterface
{
    public function prepare(RequestInterface $request): bool
    {
        return $request instanceof Http && $request->isGet() && !$request->isAjax();
    }
}
