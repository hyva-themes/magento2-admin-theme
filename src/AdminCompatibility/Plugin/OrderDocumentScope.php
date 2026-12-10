<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Grid\UiListing;
use Hyva\AdminCompatibility\Model\Sales\OrderDocuments;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Controller\Adminhtml\Order\View;
use Magento\Ui\Component\MassAction\Filter;

class OrderDocumentScope
{
    public function __construct(
        private readonly Http $request,
        private readonly AuthorizationInterface $authorization,
        private readonly OrderRepositoryInterface $orders,
        private readonly CurrentTheme $currentTheme
    ) {
    }

    public function afterGetComponent(Filter $filter, UiComponentInterface $component): UiComponentInterface
    {
        $namespace = $this->request->getParam('namespace');
        $resource = is_string($namespace) ? OrderDocuments::resource($namespace) : null;
        if ($resource === null || !$this->currentTheme->isSwitchedOn()) {
            return $component;
        }

        $orderId = $this->orderId();
        if (!$orderId || !$this->authorization->isAllowed(View::ADMIN_RESOURCE)
            || !$this->authorization->isAllowed($resource)
            || !UiListing::supportsScope($component->getContext()->getDataProvider(), ['order_id' => $orderId])
            || (int) $this->orders->get($orderId)->getEntityId() !== $orderId
        ) {
            throw new LocalizedException(__('This order document selection is unavailable.'));
        }

        return $component;
    }

    public function afterGetCollection(Filter $filter, AbstractDb $collection): AbstractDb
    {
        $namespace = $this->request->getParam('namespace');
        if (is_string($namespace) && OrderDocuments::resource($namespace) !== null && $this->currentTheme->isSwitchedOn()) {
            $collection->addFieldToFilter('main_table.order_id', $this->orderId());
        }

        return $collection;
    }

    private function orderId(): int
    {
        $id = $this->request->getUserParam('order_id');
        $submitted = $this->request->getPostValue('order_id');
        if ((!is_string($id) && !is_int($id)) || !ctype_digit((string) $id)
            || ($submitted !== null && $submitted !== (string) $id)
        ) {
            return 0;
        }

        return (int) $id;
    }
}
