<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Backend\App\Response\Http\FileFactory;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Filesystem\Io\File;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\QuoteFactory;
use Magento\Reports\Block\Adminhtml\Shopcart\Customer\Grid;
use Magento\Reports\Model\ResourceModel\Customer\Collection;
use Magento\Store\Model\StoreManagerInterface;

class CustomerCartReport
{
    private const FLAG = 'hyva_admin_customer_cart_report';
    private const EXPORTS = [
        'reports_report_shopcart_exportcustomercsv' => 'shopcart_customer.csv',
        'reports_report_shopcart_exportcustomerexcel' => 'shopcart_customer.xml',
    ];
    private const HYDRATED = 'hyva_admin_customer_cart_details';

    public function __construct(
        private readonly QuoteFactory $quotes,
        private readonly CartRepositoryInterface $carts,
        private readonly StoreManagerInterface $stores,
        private readonly Http $request,
        private readonly File $fileIo,
        private readonly CurrentTheme $currentTheme
    ) {
    }

    public function beforeCreate(
        FileFactory $factory,
        mixed $name,
        mixed $content,
        mixed $baseDir = DirectoryList::ROOT,
        mixed $contentType = 'application/octet-stream',
        mixed $contentLength = null
    ): ?array {
        $file = self::EXPORTS[strtolower($this->request->getFullActionName())] ?? null;
        if ($file === null || !$this->currentTheme->isSwitchedOn() || $name !== $file || $baseDir !== DirectoryList::ROOT
            || !is_array($content) || ($content['type'] ?? null) !== 'filename'
            || !is_string($content['value'] ?? null)
            || !preg_match('#\Aexport/[a-f0-9]{32}\.' . $this->fileIo->getPathInfo($file)['extension'] . '\z#', $content['value'])
        ) {
            return null;
        }

        // The customer export actions use ROOT, while the grid writes to VAR_DIR.
        return [$name, $content, DirectoryList::VAR_DIR, $contentType, $contentLength];
    }

    public function beforeSetCollection(Grid $grid, mixed $collection): void
    {
        if (!$collection instanceof Collection || $collection->getFlag(self::FLAG) || !$this->currentTheme->isSwitchedOn()) {
            return;
        }

        $store = $this->stores->getStore();
        $storeIds = (int) $store->getId() === 0
            ? [0]
            : array_values($this->quotes->create()->setStoreId($store->getId())->getSharedStoreIds());
        $cart = $collection->getConnection()->select()
            ->from(['cart' => $collection->getTable('quote')], ['entity_id'])
            ->where('cart.customer_id = e.entity_id')
            ->where('cart.is_active = ?', 1);
        if (!$storeIds) {
            $cart->where('cart.store_id < ?', 0);
        } elseif ($storeIds !== [0] && $storeIds !== ['*']) {
            $cart->where('cart.store_id IN (?)', $storeIds);
        }
        $collection->getSelect()->where('EXISTS (?)', $cart);
        $collection->setFlag(self::FLAG, ['stores' => $storeIds]);
    }

    public function afterLoad(Collection $collection, Collection $result): Collection
    {
        if ($collection->getFlag(self::FLAG) && !$collection->getFlag(self::HYDRATED)) {
            $collection->addCartInfo();
        }
        return $result;
    }

    public function afterClear(Collection $collection, Collection $result): Collection
    {
        if ($collection->getFlag(self::FLAG)) {
            $collection->setFlag(self::HYDRATED, false);
        }
        return $result;
    }

    public function aroundAddCartInfo(Collection $collection, callable $proceed): Collection
    {
        $scope = $collection->getFlag(self::FLAG);
        if (!$scope) {
            return $proceed();
        }
        if ($collection->getFlag(self::HYDRATED)) {
            return $collection;
        }
        $collection->setFlag(self::HYDRATED, true);

        // A cart may close between selecting the page and loading its details.
        foreach ($collection->getItems() as $key => $customer) {
            try {
                $quote = $this->carts->getForCustomer($customer->getId(), $scope['stores']);
            } catch (NoSuchEntityException) {
                $collection->removeItemByKey($key);
                continue;
            }
            $subtotal = $quote->getTotals()['subtotal'] ?? null;
            $customer->setTotal($subtotal?->getValue() ?? 0);
            $customer->setItems($quote->getItemsCollection()->count());
        }
        return $collection;
    }
}
