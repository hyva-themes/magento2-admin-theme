<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Model\ResourceModel;

class Item extends \Magento\Framework\Model\ResourceModel\Db\AbstractDb
{
    protected function _construct()
    {
        $this->_init('claude_tmp_extension_item', 'item_id');
    }
}
