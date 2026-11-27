<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Block\Adminhtml\Cms;

use Hyva\AdminCompatibility\Model\Routing\CmsFormPage;
use Magento\Backend\Block\Template;

class Editor extends Template
{
    public function __construct(
        Template\Context $context,
        private readonly CmsFormPage $page,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getFormData(): ?array
    {
        return $this->page->getPrepared();
    }
}
