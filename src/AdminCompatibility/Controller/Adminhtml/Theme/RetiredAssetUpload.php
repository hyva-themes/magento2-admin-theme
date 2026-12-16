<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Controller\Adminhtml\Theme;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;

/**
 * Takes the place of Magento's CSS and JavaScript uploads of the theme editor. Their tabs are removed, and a file
 * uploaded here would reach the storefront unchecked, so every request is refused.
 */
class RetiredAssetUpload extends Action implements HttpGetActionInterface, HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Theme::theme';

    public function execute(): ResultInterface
    {
        return $this->resultFactory->create(ResultFactory::TYPE_JSON)->setHttpResponseCode(404)->setData([
            'error' => true,
            'message' => (string) __('Uploading CSS or JavaScript to a theme is not available.'),
        ]);
    }
}
