<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Controller\Adminhtml\Product;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;

/** Reports the request only: the Delete row action must never delete sample data. */
class Ping extends \Magento\Backend\App\Action implements HttpGetActionInterface, HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Catalog::products';

    public function execute()
    {
        $this->messageManager->addSuccessMessage(__('Claude Tmp received "%1" for product %2.', $this->getRequest()->getParam('op'), $this->getRequest()->getParam('id')));
        return $this->resultRedirectFactory->create()->setRefererUrl();
    }
}
