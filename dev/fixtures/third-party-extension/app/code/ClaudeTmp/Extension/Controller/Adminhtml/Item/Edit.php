<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Controller\Adminhtml\Item;

use Magento\Framework\App\Action\HttpGetActionInterface;

class Edit extends \Magento\Backend\App\Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'ClaudeTmp_Extension::items';

    public function execute()
    {
        $page = $this->resultFactory->create(\Magento\Framework\Controller\ResultFactory::TYPE_PAGE);
        $page->setActiveMenu('ClaudeTmp_Extension::items');
        $page->getConfig()->getTitle()->prepend($this->getRequest()->getParam('id') ? __('Edit Item') : __('New Item'));
        return $page;
    }
}
