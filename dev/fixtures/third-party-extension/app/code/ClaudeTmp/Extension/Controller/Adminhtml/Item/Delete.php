<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Controller\Adminhtml\Item;

use Magento\Framework\App\Action\HttpPostActionInterface;

class Delete extends \Magento\Backend\App\Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'ClaudeTmp_Extension::items_delete';

    public function execute()
    {
        $item = $this->_objectManager->create(\ClaudeTmp\Extension\Model\Item::class)->load((int) $this->getRequest()->getParam('id'));
        if ($item->getId()) {
            $item->delete();
            $this->messageManager->addSuccessMessage(__('You deleted the item.'));
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/');
    }
}
