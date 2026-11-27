<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Widget\CmsWidgetChoices;
use Hyva\AdminCompatibility\Model\Widget\EntityChoices;
use Magento\Cms\Controller\Adminhtml\Block\Widget\Chooser as BlockChooser;
use Magento\Cms\Controller\Adminhtml\Page\Widget\Chooser as PageChooser;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\ResultInterface;

class WidgetCmsChooser
{
    public function __construct(private readonly CmsWidgetChoices $choices, private readonly JsonFactory $json)
    {
    }

    public function aroundExecute(BlockChooser|PageChooser $action, callable $proceed): ResultInterface
    {
        if ($action->getRequest()->getParam(EntityChoices::REQUEST_PARAM) !== '1') {
            return $proceed();
        }

        $result = $this->json->create()->setHeader('Cache-Control', 'private, no-store', true);
        $choices = $this->choices->read($action instanceof BlockChooser ? 'block' : 'page');

        return $choices === null ? $result->setHttpResponseCode(400)->setData([]) : $result->setData($choices);
    }
}
