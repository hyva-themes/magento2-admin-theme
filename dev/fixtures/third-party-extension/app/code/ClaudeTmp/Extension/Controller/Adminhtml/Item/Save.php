<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Controller\Adminhtml\Item;

use Magento\Framework\App\Action\HttpPostActionInterface;

class Save extends \Magento\Backend\App\Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'ClaudeTmp_Extension::items_save';

    public function execute()
    {
        $data = (array) $this->getRequest()->getPostValue();
        $item = $this->_objectManager->create(\ClaudeTmp\Extension\Model\Item::class);
        if (!empty($data['item_id'])) {
            $item->load((int) $data['item_id']);
        } else {
            unset($data['item_id']);
        }
        $item->addData(['title' => (string) ($data['title'] ?? ''), 'is_active' => (int) ($data['is_active'] ?? 0)]);
        try {
            $item->save();
            $this->messageManager->addSuccessMessage(__('You saved the item.'));
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        }
        $redirect = $this->resultRedirectFactory->create();
        return $this->getRequest()->getParam('back') ? $redirect->setPath('*/*/edit', ['id' => $item->getId()]) : $redirect->setPath('*/*/');
    }
}
