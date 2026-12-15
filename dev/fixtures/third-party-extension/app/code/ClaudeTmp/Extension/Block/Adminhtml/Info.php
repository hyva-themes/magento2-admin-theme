<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Block\Adminhtml;

class Info extends \Magento\Backend\Block\Template
{
    public function __construct(
        \Magento\Backend\Block\Template\Context $context,
        private readonly \ClaudeTmp\Extension\Model\Broken $broken,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function isBroken(string $part): bool
    {
        return $this->broken->is($part);
    }
}
