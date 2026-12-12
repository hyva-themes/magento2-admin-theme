<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Ui\Component\Listing\Column;

class ItemActions extends \Magento\Ui\Component\Listing\Columns\Column
{
    public function prepareDataSource(array $dataSource)
    {
        $dataSource['data']['items'] ??= [];
        foreach ($dataSource['data']['items'] as &$item) {
            $id = $item['item_id'];
            $item[$this->getData('name')] = [
                'edit' => ['href' => $this->getContext()->getUrl('claude_tmp/item/edit', ['id' => $id]), 'label' => __('Edit')],
                'delete' => [
                    'href' => $this->getContext()->getUrl('claude_tmp/item/delete', ['id' => $id]),
                    'label' => __('Delete'),
                    'confirm' => ['title' => __('Delete %1', $item['title']), 'message' => __('Delete this item?')],
                    'post' => true,
                ],
            ];
        }
        return $dataSource;
    }
}
