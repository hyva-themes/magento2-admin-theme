<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Magento\Framework\View\Element\UiComponentInterface;
use Magento\InventorySalesAdminUi\Model\ResourceModel\GetStockIdsBySourceCodes;
use Magento\InventorySalesAdminUi\Model\ResourceModel\GetStockNamesByIds;
use Magento\InventorySalesAdminUi\Ui\Component\Listing\Column\SalableQuantity;

class StockAssignments implements BatchDataSourceInterface
{
    private ?array $assignments = null;

    public function supportsBatch(UiComponentInterface $column): bool
    {
        return $column::class === SalableQuantity::class;
    }

    public function prepareDataSource(UiComponentInterface $column, array $dataSource): array
    {
        $previous = $this->assignments;
        $this->assignments = [];
        try {
            return $column->prepareDataSource($dataSource);
        } finally {
            $this->assignments = $previous;
        }
    }

    public function aroundExecute(
        GetStockIdsBySourceCodes|GetStockNamesByIds $subject,
        callable $proceed,
        array $criteria
    ): array {
        if ($this->assignments === null) {
            return $proceed($criteria);
        }
        $key = serialize($criteria);
        return $this->assignments[$subject::class][$key] ??= $proceed($criteria);
    }
}
