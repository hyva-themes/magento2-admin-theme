<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Controller\Adminhtml\Theme;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Area;
use Magento\Framework\View\Design\Theme\FlyweightFactory;
use Magento\Theme\Controller\Adminhtml\System\Design\Theme\UploadJs as MagentoUploadJs;
use Magento\Theme\Model\Theme;

class UploadJs extends MagentoUploadJs implements HttpPostActionInterface
{
    public function execute()
    {
        if ($this->getRequest()->isPost()) {
            $id = $this->getRequest()->getParam('id');
            $theme = (is_string($id) || is_int($id)) && ctype_digit((string) $id) && (int) $id > 0
                ? $this->_objectManager->get(FlyweightFactory::class)->create((int) $id) : null;
            if (!$theme instanceof Theme || (int) $theme->getId() !== (int) $id
                || $theme->getArea() !== Area::AREA_FRONTEND || !$theme->isVirtual() || !$theme->isEditable()
            ) {
                $this->getResponse()->setHttpResponseCode(404);
                $this->getResponse()->representJson(json_encode([
                    'error' => true, 'message' => (string) __('This theme cannot be edited.'),
                ], JSON_THROW_ON_ERROR));
                return null;
            }
        }

        return parent::execute();
    }
}
