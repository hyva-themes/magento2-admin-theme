<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Block\Adminhtml\Order;

use Magento\Backend\Block\Widget\Tab\TabInterface;

class AjaxTab extends \Magento\Backend\Block\Template implements TabInterface
{
    public function getTabLabel() { return __('Claude Tmp Ajax'); }
    public function getTabTitle() { return __('Claude Tmp Ajax'); }
    public function canShowTab() { return true; }
    public function isHidden() { return false; }
    public function getTabClass() { return 'ajax only'; }
    public function getClass() { return $this->getTabClass(); }

    public function getTabUrl()
    {
        return $this->getUrl('claude_tmp/order/tab', ['order_id' => $this->getRequest()->getParam('order_id')]);
    }
}
