<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Magento\Framework\View\Element\UiComponentInterface;

interface BatchDataSourceInterface
{
    public function supportsBatch(UiComponentInterface $column): bool;

    public function prepareDataSource(UiComponentInterface $column, array $dataSource): array;
}
