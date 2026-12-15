<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Observer;

use ClaudeTmp\Extension\Model\Values;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

/** Counts order saves, like an ERP connector that reacts to every order change. */
class OrderSaved implements ObserverInterface
{
    public function __construct(private readonly Values $values)
    {
    }

    public function execute(Observer $observer)
    {
        $order = $observer->getEvent()->getOrder();
        $data = $this->values->load('order', (int) $order->getId());
        $data['saves'] = ($data['saves'] ?? 0) + 1;
        $data['state'] = $order->getState();
        $this->values->save('order', (int) $order->getId(), $data);
    }
}
