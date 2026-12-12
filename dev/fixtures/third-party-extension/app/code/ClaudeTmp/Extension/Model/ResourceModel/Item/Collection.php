<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Model\ResourceModel\Item;

class Collection extends \Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection
{
    protected $_idFieldName = 'item_id';

    protected function _construct()
    {
        $this->_init(\ClaudeTmp\Extension\Model\Item::class, \ClaudeTmp\Extension\Model\ResourceModel\Item::class);
    }
}
