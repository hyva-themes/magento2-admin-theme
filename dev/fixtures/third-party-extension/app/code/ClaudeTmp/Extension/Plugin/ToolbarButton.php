<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Plugin;

/** Adds a toolbar button to Magento's order and invoice view. */
class ToolbarButton
{
    public function beforeSetLayout($subject, $layout)
    {
        $id = $subject instanceof \Magento\Sales\Block\Adminhtml\Order\View
            ? (int) $subject->getOrderId() : (int) $subject->getRequest()->getParam('invoice_id');
        $url = $subject->getUrl('claude_tmp/order/ping', ['id' => $id, 'op' => 'button']);
        $subject->addButton('claude_tmp_button', [
            'label' => __('Claude Tmp Action'),
            'onclick' => "setLocation('" . $url . "')",
            'class' => 'claude-tmp-button',
        ]);
        return null;
    }
}
