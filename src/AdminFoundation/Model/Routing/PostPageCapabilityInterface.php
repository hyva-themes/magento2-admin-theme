<?php
declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Routing;

use Magento\Framework\App\Request\Http;

interface PostPageCapabilityInterface extends ThemeRouteCapabilityInterface
{
    public function acceptsPostPage(Http $request): bool;
}
