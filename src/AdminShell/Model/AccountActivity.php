<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model;

use Hyva\AdminFoundation\Model\Routing\RouteCapabilityInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\View;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Security\Controller\Adminhtml\Session\Activity;

class AccountActivity implements RouteCapabilityInterface
{
    private const ROUTE = 'security_session_activity';

    public function __construct(
        private readonly Http $request,
        private readonly DesignInterface $design,
        private readonly AuthorizationInterface $authorization
    ) {
    }

    public function beforeLoadLayout(View $view): void
    {
        if ($this->request->getFullActionName() === self::ROUTE) {
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
        }
    }

    public function prepare(RequestInterface $request): bool
    {
        return $request instanceof Http && $request->isGet() && !$request->isAjax()
            && $this->authorization->isAllowed(Activity::ADMIN_RESOURCE);
    }
}
