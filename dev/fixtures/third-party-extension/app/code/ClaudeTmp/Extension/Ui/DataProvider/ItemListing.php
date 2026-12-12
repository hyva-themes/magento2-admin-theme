<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Ui\DataProvider;

class ItemListing extends \Magento\Framework\View\Element\UiComponent\DataProvider\DataProvider
{
    public function getData()
    {
        if (\Magento\Framework\App\ObjectManager::getInstance()->get(\ClaudeTmp\Extension\Model\Broken::class)->is('data_provider')) {
            throw new \RuntimeException('Claude Tmp listing data provider failed on purpose.');
        }
        return parent::getData();
    }
}
