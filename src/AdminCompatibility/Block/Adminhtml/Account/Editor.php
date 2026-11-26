<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Block\Adminhtml\Account;

use Hyva\AdminCompatibility\Model\Routing\AccountPage;
use Magento\Backend\Block\Template;
use Magento\Framework\Data\Form;
use Magento\User\ViewModel\PasswordConfig;

class Editor extends Template
{
    public function __construct(
        Template\Context $context,
        private readonly AccountPage $page,
        private readonly PasswordConfig $passwordConfig,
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
        return $this->passwordConfig->getMinimumPasswordLength();
    }
}
