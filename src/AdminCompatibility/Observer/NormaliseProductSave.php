<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Observer;

use Hyva\AdminCompatibility\Model\Product\Form;
use Hyva\AdminCompatibility\Model\Product\SaveRequest\NativeSave;
use Hyva\AdminCompatibility\Model\Product\SaveRequest\Normaliser;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Registry;
use Magento\Store\Model\StoreFactory;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Give Magento's product save controller, and the plugins and observers of other modules, the native editor's
 * request as Magento's product form posts it. Runs before the controller's plugins (catalog_product_save predispatch).
 */
class NormaliseProductSave implements ObserverInterface
{
    private const DRAFT = 'catalog_product';
    private const REGISTERED = ['product', 'current_product', 'current_store'];

    /**
     * @param NativeSave $save
     * @param Form $form
     * @param ProductRepositoryInterface $products
     * @param Registry $registry
     * @param StoreFactory $storeFactory
     * @param StoreManagerInterface $stores
     * @param DataPersistorInterface $drafts
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly NativeSave $save,
        private readonly Form $form,
        private readonly ProductRepositoryInterface $products,
        private readonly Registry $registry,
        private readonly StoreFactory $storeFactory,
        private readonly StoreManagerInterface $stores,
        private readonly DataPersistorInterface $drafts,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Keep the native editor's request and give Magento's controller the request as Magento's form posts it.
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $request = $observer->getEvent()->getRequest();
        if (!$request instanceof Http || !$request->isPost() || $this->save->isActive()) {
            return;
        }
        $native = (array) $request->getPostValue();
        $own = array_filter(
            array_keys($native),
            static fn ($key) => str_starts_with((string) $key, Normaliser::OWN_FIELDS)
        );
        if (!$own) {
            return;
        }
        $id = (int) $request->getParam('id');
        $store = (int) $request->getParam('store', 0);
        $product = $id ? $this->stored($id, $store) : null;
        $magento = $product ? $this->magentoSubmission($product, $store) : null;
        $this->save->start($native, $magento, $store !== 0, (string) $product?->getTypeId());
    }

    /**
     * The stored product of the save, loaded on its own so Magento's controller loads it afresh.
     *
     * @param int $id
     * @param int $store
     * @return Product|null
     */
    private function stored(int $id, int $store): ?Product
    {
        try {
            $product = $this->products->getById($id, true, $store, true);
        } catch (\Exception) {
            return null;
        }
        return $product instanceof Product ? $product : null;
    }

    /**
     * Magento's form data for the stored product, built as Magento's product edit page builds it.
     *
     * @param Product $product
     * @param int $store
     * @return array|null
     */
    private function magentoSubmission(Product $product, int $store): ?array
    {
        $registered = [];
        foreach (self::REGISTERED as $key) {
            $registered[$key] = $this->registry->registry($key);
            $this->registry->unregister($key);
        }
        $previousStore = $this->stores->getStore()->getId();
        $draft = $this->drafts->get(self::DRAFT);
        try {
            $this->registry->register('product', $product);
            $this->registry->register('current_product', $product);
            $this->registry->register('current_store', $this->storeFactory->create()->load($store));
            $this->stores->setCurrentStore($store);
            if ($draft !== null) {
                $this->drafts->clear(self::DRAFT);
            }
            return $this->form->magentoSubmission($product);
        } catch (\Throwable $error) {
            $this->logger->warning('Could not build the product form data of a save.', ['exception' => $error]);
            return null;
        } finally {
            $this->stores->setCurrentStore($previousStore);
            if ($draft !== null) {
                $this->drafts->set(self::DRAFT, $draft);
            }
            foreach ($registered as $key => $value) {
                $this->registry->unregister($key);
                if ($value !== null) {
                    $this->registry->register($key, $value);
                }
            }
            if (method_exists($this->products, 'cleanCache')) {
                $this->products->cleanCache();
            }
        }
    }
}
