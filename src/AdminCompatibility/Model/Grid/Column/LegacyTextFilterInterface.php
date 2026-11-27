<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Magento\Backend\Block\Widget\Grid\Column\Filter\AbstractFilter;

interface LegacyTextFilterInterface extends LegacyRendererInterface
{
    public function supportsTextFilter(AbstractFilter $filter): bool;
}
