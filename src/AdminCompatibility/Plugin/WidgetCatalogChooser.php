<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Widget\CatalogWidgetChoices;
use Hyva\AdminCompatibility\Model\Widget\EntityChoices;
use Magento\Catalog\Controller\Adminhtml\Category\Widget\Chooser as CategoryChooser;
use Magento\Catalog\Controller\Adminhtml\Product\Widget\Chooser as ProductChooser;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Widget\Controller\Adminhtml\Widget\Instance\Categories as PlacementCategories;
use Magento\Widget\Controller\Adminhtml\Widget\Instance\Products as PlacementProducts;

class WidgetCatalogChooser
{
    public function __construct(private readonly CatalogWidgetChoices $choices, private readonly JsonFactory $json)
    {
    }

    public function aroundExecute(
        ProductChooser|CategoryChooser|PlacementProducts|PlacementCategories $action,
        callable $proceed
    ): ?ResultInterface {
        if ($action->getRequest()->getParam(EntityChoices::REQUEST_PARAM) !== '1') {
            return $proceed();
        }
        $result = $this->json->create()->setHeader('Cache-Control', 'private, no-store', true);
        if (!$action->getRequest()->isPost()) {
            return $result->setHttpResponseCode(405)->setData([]);
        }

        $kind = $action instanceof ProductChooser || $action instanceof PlacementProducts ? 'product' : 'category';
        $choices = $this->choices->read($kind, $action instanceof PlacementProducts || $action instanceof PlacementCategories);
        return $choices === null ? $result->setHttpResponseCode(400)->setData([]) : $result->setData($choices);
    }
}
