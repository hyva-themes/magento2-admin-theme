<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\Column\BatchDataSourceInterface;
use Magento\Framework\View\Element\UiComponent\Context;
use Magento\Framework\View\Element\UiComponentInterface;

class ListingContext extends Context
{
    /** @var BatchDataSourceInterface[] */
    private array $batchColumns = [];

    public function setBatchColumns(array $columns): void
    {
        $this->batchColumns = $columns;
    }

    protected function prepareDataSource(array &$data, UiComponentInterface $component): void
    {
        if (!$component->getChildComponents()) {
            foreach ($this->batchColumns as $adapter) {
                if ($adapter->supportsBatch($component)) {
                    $data = $adapter->prepareDataSource($component, $data);
                    return;
                }
            }
        }
        parent::prepareDataSource($data, $component);
    }
}
