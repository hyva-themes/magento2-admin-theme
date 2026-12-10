<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Framework\Acl\Builder;
use Magento\Framework\App\Request\Http;
use Magento\Integration\Api\IntegrationServiceInterface;

class IntegrationAcl
{
    public function __construct(
        private readonly Http $request,
        private readonly Builder $acl,
        private readonly CurrentTheme $currentTheme
    ) {
    }

    public function aroundGet(IntegrationServiceInterface $service, callable $proceed, mixed $id): mixed
    {
        if (!str_starts_with($this->request->getFullActionName(), 'adminhtml_integration_')
            || !$this->currentTheme->isSwitchedOn()
        ) {
            return $proceed($id);
        }
        try {
            return $proceed($id);
        } finally {
            // The target integration's ACL cannot answer subsequent admin actor checks.
            $this->acl->resetRuntimeAcl();
        }
    }
}
