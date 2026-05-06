<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Controller\Adminhtml\Rulechooser;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;

/**
 * Lightweight JSON product search endpoint backing the Alpine SKU chooser
 * on the rule conditions widget. Replaces the legacy
 * `catalog_rule/promo_widget/chooser/attribute/sku/...` HTML grid which is
 * Prototype/jQuery-driven and broken under the reset theme.
 */
class Products extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_CatalogRule::promo_catalog';

    public function __construct(
        Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly ProductCollectionFactory $productCollectionFactory
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $query = trim((string) $this->getRequest()->getParam('q', ''));
        $page = max(1, (int) $this->getRequest()->getParam('p', 1));
        $pageSize = 20;

        $collection = $this->productCollectionFactory->create()
            ->addAttributeToSelect(['sku', 'name', 'type_id', 'attribute_set_id'])
            ->setPageSize($pageSize)
            ->setCurPage($page);

        if ($query !== '') {
            $collection->addFieldToFilter([
                ['attribute' => 'sku', 'like' => '%' . $query . '%'],
                ['attribute' => 'name', 'like' => '%' . $query . '%'],
            ]);
        }

        $items = [];
        foreach ($collection as $product) {
            /** @var ProductInterface $product */
            $items[] = [
                'id'   => (int) $product->getId(),
                'sku'  => (string) $product->getSku(),
                'name' => (string) $product->getName(),
                'type' => (string) $product->getTypeId(),
            ];
        }

        return $this->jsonFactory->create()->setData([
            'items'    => $items,
            'page'     => $page,
            'pageSize' => $pageSize,
            'total'    => (int) $collection->getSize(),
        ]);
    }
}
