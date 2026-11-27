<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Hyva\AdminFoundation\Model\Routing\RouteCapabilityInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\RequestInterface;

class PageBuilderTemplates implements SourceInterface, RouteCapabilityInterface
{
    public function __construct(
        private readonly UiListing $listing,
        private readonly ScopeConfigInterface $config
    ) {
    }

    public function prepare(RequestInterface $request): bool
    {
        return $this->config->isSetFlag('cms/pagebuilder/enabled') && $this->listing->prepare($request);
    }

    public function getGrid(): array
    {
        return $this->listing->getGrid();
    }
}
