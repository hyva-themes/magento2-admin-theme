<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Controller\Adminhtml\Item;

use Magento\Framework\App\Action\HttpPostActionInterface;

class MassDelete extends \Magento\Backend\App\Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'ClaudeTmp_Extension::items_delete';

    public function execute()
    {
        $filter = $this->_objectManager->get(\Magento\Ui\Component\MassAction\Filter::class);
        $collection = $filter->getCollection($this->_objectManager->create(\ClaudeTmp\Extension\Model\ResourceModel\Item\Collection::class));
        $count = 0;
        foreach ($collection as $item) {
            $item->delete();
            $count++;
        }
        $this->messageManager->addSuccessMessage(__('Deleted %1 item(s).', $count));
        return $this->resultRedirectFactory->create()->setPath('*/*/');
    }
}
