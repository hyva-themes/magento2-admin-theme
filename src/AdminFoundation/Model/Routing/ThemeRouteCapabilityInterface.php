<?php
declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Routing;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Design\ThemeInterface;

interface ThemeRouteCapabilityInterface
{
    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool;
}
