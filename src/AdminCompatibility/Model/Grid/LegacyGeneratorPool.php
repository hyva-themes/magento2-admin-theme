<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Framework\View\Layout\GeneratorPool;

class LegacyGeneratorPool extends GeneratorPool
{
    protected function addGenerators(array $generators): void
    {
        parent::addGenerators($generators);
        // Preflight must leave Magento's shared page configuration for the real layout.
        unset($this->generators['head'], $this->generators['body']);
    }
}
