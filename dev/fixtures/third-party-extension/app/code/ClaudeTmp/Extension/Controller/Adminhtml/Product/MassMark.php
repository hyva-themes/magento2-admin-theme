<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Controller\Adminhtml\Product;

use Magento\Framework\App\Action\HttpPostActionInterface;

class MassMark extends \Magento\Backend\App\Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Catalog::products';

    public function execute()
    {
        $filter = $this->_objectManager->get(\Magento\Ui\Component\MassAction\Filter::class);
        $count = $filter->getCollection($this->_objectManager->create(\Magento\Catalog\Model\ResourceModel\Product\Collection::class))->getSize();
        $this->messageManager->addSuccessMessage(__('Claude Tmp marked %1 record(s).', $count));
        return $this->resultRedirectFactory->create()->setRefererUrl();
    }
}
