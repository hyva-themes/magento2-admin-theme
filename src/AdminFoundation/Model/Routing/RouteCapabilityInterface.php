<?php
declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Routing;

use Magento\Framework\App\RequestInterface;

interface RouteCapabilityInterface
{
    public function prepare(RequestInterface $request): bool;
}
