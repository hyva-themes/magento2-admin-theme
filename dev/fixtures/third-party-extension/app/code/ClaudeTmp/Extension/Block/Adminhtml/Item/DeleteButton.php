<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Block\Adminhtml\Item;

use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;

class DeleteButton implements ButtonProviderInterface
{
    public function __construct(private readonly \Magento\Backend\Block\Widget\Context $context)
    {
    }

    public function getButtonData()
    {
        $id = (int) $this->context->getRequest()->getParam('id');
        if (!$id) {
            return [];
        }
        $url = $this->context->getUrlBuilder()->getUrl('claude_tmp/item/delete', ['id' => $id]);
        return [
            'label' => __('Delete Item'),
            'class' => 'delete',
            'on_click' => 'deleteConfirm(\'' . __('Are you sure you want to do this?') . '\', \'' . $url . '\', {"data": {}})',
            'sort_order' => 20,
        ];
    }
}
