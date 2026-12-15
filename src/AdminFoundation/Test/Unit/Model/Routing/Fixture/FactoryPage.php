<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\Model\Routing\Fixture;

use Hyva\AdminFoundation\Model\Routing\PageHooksInterface;
use Magento\Framework\View\Result\PageFactory;

class FactoryPage implements PageHooksInterface
{
    public array $calls = [];

    public function beforeCreate(PageFactory $factory, $isView = false, array $arguments = []): ?array
    {
        $this->calls[] = ['beforeCreate', $isView, $arguments];
        return $isView ? null : [$isView, ['isIsolated' => true] + $arguments];
    }
}
