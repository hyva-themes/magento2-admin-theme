<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Framework\DataObject;

interface LegacyRendererInterface
{
    public function supports(Column $column): bool;

    public function getCell(): string;

    public function value(Column $column, DataObject $item): string|array|null;
}
