<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Ui\Component\Listing\Column;

class Label extends \Magento\Ui\Component\Listing\Columns\Column
{
    public function prepareDataSource(array $dataSource)
    {
        $dataSource['data']['items'] ??= [];
        foreach ($dataSource['data']['items'] as &$item) {
            $item[$this->getData('name')] = 'TMP-' . ($item['entity_id'] ?? '?');
        }
        return $dataSource;
    }
}
