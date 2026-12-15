<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Observer;

use ClaudeTmp\Extension\Model\Broken;
use ClaudeTmp\Extension\Model\Values;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

/** Saves the extension fields posted with the product, category and CMS page forms. */
class SaveValues implements ObserverInterface
{
    public function __construct(private readonly RequestInterface $request, private readonly Values $values, private readonly Broken $broken)
    {
    }

    public function execute(Observer $observer)
    {
        $event = $observer->getEvent()->getName();
        if ($event === 'catalog_product_save_after') {
            if ($this->broken->is('save_plugin')) {
                throw new \RuntimeException('Claude Tmp product save observer failed on purpose.');
            }
            $posted = array_filter((array) $this->request->getParam('product'),
                static fn ($key): bool => str_starts_with((string) $key, 'claude_tmp_'), ARRAY_FILTER_USE_KEY);
            if ($posted) {
                $this->values->save('product', (int) $observer->getProduct()->getId(), $posted);
            }
            return;
        }
        $posted = $this->request->getParam('claude_tmp_text');
        if ($posted === null) {
            return;
        }
        $entity = $event === 'cms_page_save_after' ? $observer->getEvent()->getObject() : $observer->getCategory();
        $this->values->save($event === 'cms_page_save_after' ? 'cms_page' : 'category', (int) $entity->getId(), ['claude_tmp_text' => (string) $posted]);
    }
}
