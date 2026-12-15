<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Model;

class Item extends \Magento\Framework\Model\AbstractModel
{
    protected function _construct()
    {
        $this->_init(ResourceModel\Item::class);
    }
}
