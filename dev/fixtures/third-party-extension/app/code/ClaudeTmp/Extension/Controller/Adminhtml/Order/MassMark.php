<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Controller\Adminhtml\Order;

use Magento\Framework\App\Action\HttpPostActionInterface;

class MassMark extends \Magento\Backend\App\Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Sales::sales_order';

    public function execute()
    {
        $filter = $this->_objectManager->get(\Magento\Ui\Component\MassAction\Filter::class);
        $count = $filter->getCollection($this->_objectManager->create(\Magento\Sales\Model\ResourceModel\Order\Grid\Collection::class))->getSize();
        $this->messageManager->addSuccessMessage(__('Claude Tmp marked %1 record(s).', $count));
        return $this->resultRedirectFactory->create()->setRefererUrl();
    }
}
