<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes 2020-present. All rights reserved.
 * This product is licensed per Magento install
 * See https://hyva.io/license
 */
declare(strict_types=1);

namespace Hyva\AdminThemeNext\Block\Adminhtml\Editor;

use Magento\Backend\Block\Template;

class Container extends Template
{
    public function getFieldCode(): string
    {
        return (string) $this->getRequest()->getParam('field', '');
    }

    public function getRequestId(): string
    {
        return (string) $this->getRequest()->getParam('request_id', '');
    }
}
