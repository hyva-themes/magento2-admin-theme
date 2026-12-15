<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Block\Adminhtml\Item;

use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;

class SaveButton implements ButtonProviderInterface
{
    public function getButtonData()
    {
        return [
            'label' => __('Save Item'),
            'class' => 'save primary',
            'data_attribute' => ['mage-init' => ['button' => ['event' => 'save']], 'form-role' => 'save'],
            'sort_order' => 90,
        ];
    }
}
