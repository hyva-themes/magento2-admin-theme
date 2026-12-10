<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Block\Adminhtml\Account;

use Hyva\AdminCompatibility\Model\Form\AdminPasswordLength;
use Hyva\AdminCompatibility\Model\Routing\AccountPage;
use Magento\Backend\Block\Template;
use Magento\Framework\Data\Form;

class Editor extends Template
{
    public function __construct(
        Template\Context $context,
        private readonly AccountPage $page,
        private readonly AdminPasswordLength $passwordLength,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getPreparedForm(): ?Form
    {
        return $this->page->getPrepared();
    }

    public function getDraftProof(): string
    {
        return $this->page->getDraftProof();
    }

    public function getResetUrl(): ?string
    {
        return $this->page->getResetUrl();
    }

    public function getMinimumPasswordLength(): int
    {
        return $this->passwordLength->getMinimum();
    }
}
