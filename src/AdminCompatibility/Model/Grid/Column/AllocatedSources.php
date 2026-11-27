<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Interception\PluginListInterface;
use Magento\Framework\ObjectManager\ConfigInterface;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\InventoryShippingAdminUi\Model\ResourceModel\GetAllocatedSourcesForOrder;
use Magento\InventoryShippingAdminUi\Ui\Component\Listing\Column\AllocatedSources as InventoryColumn;

class AllocatedSources implements TextAdapterInterface, BatchDataSourceInterface
{
    public function __construct(
        private readonly ResourceConnection $resources,
        private readonly ConfigInterface $objectConfig,
        private readonly PluginListInterface $plugins
    ) {
    }

    public function supports(UiComponentInterface $column): bool
    {
        $config = $column->getData('config');

        return $column instanceof InventoryColumn
            && ($config['component'] ?? null) === 'Magento_InventoryShippingAdminUi/js/order/grid/cell/allocated-sources'
            && !isset($config['bodyTmpl']);
    }

    public function supportsBatch(UiComponentInterface $column): bool
    {
        $service = GetAllocatedSourcesForOrder::class;
        return $column::class === InventoryColumn::class && $this->supports($column)
            && $this->objectConfig->getPreference($service) === $service
            && !$this->plugins->getNext($service, 'execute');
    }

    public function prepareDataSource(UiComponentInterface $column, array $dataSource): array
    {
        $items = $dataSource['data']['items'] ?? [];
        if (!$items || empty($dataSource['data']['totalRecords'])) {
            return $dataSource;
        }

        $sales = $this->resources->getConnection('sales');
        $shipments = $sales->fetchPairs($sales->select()
            ->from($this->resources->getTableName('sales_shipment', 'sales'), ['entity_id', 'order_id'])
            ->where('order_id IN (?)', array_map('intval', array_column($items, 'entity_id'))));
        $byOrder = [];
        if ($shipments) {
            $inventory = $this->resources->getConnection();
            $records = $inventory->fetchAll($inventory->select()
                ->from(['source' => $this->resources->getTableName('inventory_source')], ['source_code', 'name'])
                ->joinInner(
                    ['assignment' => $this->resources->getTableName('inventory_shipment_source')],
                    'assignment.source_code = source.source_code',
                    ['shipment_id']
                )
                ->where('assignment.shipment_id IN (?)', array_keys($shipments))
                ->order('source.source_code ASC'));
            foreach ($records as $record) {
                $byOrder[$shipments[$record['shipment_id']]][$record['source_code']] = $record['name'];
            }
        }

        foreach ($items as &$item) {
            $item['allocated_sources'] = array_values($byOrder[(int) $item['entity_id']] ?? []);
        }
        unset($item);
        $dataSource['data']['items'] = $items;
        return $dataSource;
    }

    public function normalise(mixed $value): ?string
    {
        if ($value === null) {
            return '';
        }
        if (!is_array($value)) {
            return null;
        }
        foreach ($value as $source) {
            if (!is_string($source)) {
                return null;
            }
        }

        return implode(', ', $value);
    }
}
