<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Model\Config;

class Upper extends \Magento\Framework\App\Config\Value
{
    public function beforeSave()
    {
        $this->setValue(strtoupper((string) $this->getValue()));
        return parent::beforeSave();
    }
}
