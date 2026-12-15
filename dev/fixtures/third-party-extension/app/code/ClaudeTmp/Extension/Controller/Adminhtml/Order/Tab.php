<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Controller\Adminhtml\Order;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Action\HttpGetActionInterface;

class Tab extends \Magento\Backend\App\Action implements HttpPostActionInterface, HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Sales::sales_order';

    public function execute()
    {
        if ($this->_objectManager->get(\ClaudeTmp\Extension\Model\Broken::class)->is('ajax_tab')) {
            throw new \RuntimeException('Claude Tmp AJAX tab failed on purpose.');
        }
        $result = $this->resultFactory->create(\Magento\Framework\Controller\ResultFactory::TYPE_RAW);
        return $result->setContents('<div data-claude-tmp-ajax-tab><p>' . __('Claude Tmp AJAX tab for order %1', (int) $this->getRequest()->getParam('order_id')) . '</p></div>');
    }
}
