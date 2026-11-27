<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Framework\View\Layout;
use Magento\Framework\View\Layout\ProcessorInterface;

class LegacyLayout extends Layout
{
    public function prepare(ProcessorInterface $update): void
    {
        $this->_update = $update;
        $this->generateXml();
        $this->generateElements();
    }
}
