<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Framework\View\Element\UiComponent\ContextFactory;

class ListingContextFactory extends ContextFactory
{
    public const INSTANCE_NAME = ListingContext::class;
}
