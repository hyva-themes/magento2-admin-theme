<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Block\Adminhtml\Order;

use Magento\Backend\Block\Widget\Tab\TabInterface;

class Tab extends \Magento\Backend\Block\Template implements TabInterface
{
    protected $_template = 'ClaudeTmp_Extension::order/tab.phtml';

    public function getTabLabel() { return __('Claude Tmp'); }
    public function getTabTitle() { return __('Claude Tmp'); }
    public function canShowTab() { return true; }
    public function isHidden() { return false; }

    public function getOrderId(): int
    {
        return (int) $this->getRequest()->getParam('order_id');
    }
}
