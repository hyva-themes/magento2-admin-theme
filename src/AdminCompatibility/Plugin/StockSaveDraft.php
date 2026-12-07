<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Inventory\StockDraft;
use Hyva\AdminCompatibility\Model\RedirectTarget;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\Framework\Model\AbstractModel;
use Magento\Inventory\Model\ResourceModel\Stock as StockResource;
use Magento\InventoryAdminUi\Controller\Adminhtml\Stock\Save;
use Magento\InventoryApi\Api\Data\StockInterface;
use Magento\InventoryApi\Api\StockRepositoryInterface;

class StockSaveDraft implements ObserverInterface
{
    private ?Http $creating = null;
    private ?StockInterface $stock = null;
    private ?int $createdId = null;

    public function __construct(
        private readonly StockDraft $draft,
        private readonly StockRepositoryInterface $stocks,
        private readonly AuthorizationInterface $authorization,
        private readonly Validator $formKey,
        private readonly ManagerInterface $messages,
        private readonly RedirectFactory $redirects
    ) {
    }

    public function aroundExecute(Save $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        if (!$request instanceof Http || !$request->isPost() || !$this->authorization->isAllowed(Save::ADMIN_RESOURCE)
            || !$this->formKey->validate($request)
        ) {
            return $proceed();
        }
        $post = $request->getPostValue();
        $general = $post['general'] ?? null;
        if (!is_array($general) || ($post['form_key'] ?? null) !== $request->getParam('form_key')
            || $general !== $request->getParam('general')
            || ($post['sales_channels'] ?? null) !== $request->getParam('sales_channels')
            || ($post['sources'] ?? null) !== $request->getParam('sources')
        ) {
            return $proceed();
        }
        $id = $general['stock_id'] ?? null;
        $owner = $id === null ? $this->draft->flow($request) : filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ((!is_int($owner) && !is_string($owner)) || !$this->draft->matches($request, $owner)) {
            return $proceed();
        }
        if (is_string($owner) && ($created = $this->draft->createdStock($owner))) {
            $this->messages->addNoticeMessage(__('This form already created a stock. Open a new form to create another one.'));

            return $this->redirects->create()->setPath('inventory/stock/edit', ['stock_id' => $created]);
        }

        $before = $this->messages->getMessages()->getItems();
        $this->creating = is_string($owner) ? $request : null;
        try {
            $result = $proceed();
            $createdId = $this->createdId;
        } finally {
            $this->creating = null;
            $this->stock = null;
            $this->createdId = null;
        }

        if (!$result instanceof Redirect) {
            return $result;
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep the original encoded URI components for the redirect check.
        $path = (string) parse_url(RedirectTarget::url($result), PHP_URL_PATH);
        if (!preg_match('~/inventory/stock/(?:index|edit|new)(?:/|$)~i', $path)) {
            return $result;
        }
        if ($this->hasNewMessage(MessageInterface::TYPE_SUCCESS, $before)) {
            if (is_string($owner) && $createdId) {
                $this->draft->bindCreatedStock($owner, $createdId);
            }
            $this->draft->clear($owner);
        } elseif ($this->hasNewMessage(MessageInterface::TYPE_ERROR, $before)) {
            $this->recover($result, $owner, $createdId, $post);
        }

        return $result;
    }

    public function execute(Observer $observer): void
    {
        $data = $observer->getEvent();
        $stock = $data->getStock();
        if ($this->creating !== null && $data->getRequest() === $this->creating
            && $stock instanceof StockInterface && !$stock->getStockId()
        ) {
            $this->stock = $stock;
        }
    }

    public function afterSave(StockResource $resource, mixed $result, AbstractModel $stock): mixed
    {
        if ($this->stock === $stock) {
            $this->createdId = (int) $this->stock->getStockId();
        }

        return $result;
    }

    private function recover(Redirect $result, int|string $owner, ?int $createdId, array $post): void
    {
        if ($createdId || is_int($owner)) {
            $id = $createdId ?: $owner;
            try {
                $this->stocks->get($id);
            } catch (NoSuchEntityException) {
                $this->draft->clear($owner);
                return;
            }
            if ($createdId && is_string($owner)) {
                $this->draft->bindCreatedStock($owner, $createdId);
                $this->draft->clear($owner);
                $this->messages->addNoticeMessage(__('Magento created this stock before the error. Review the assignments before retrying.'));
            }
            $owner = $id;
        }

        $this->draft->remember($owner, $post);
        $result->setPath(is_int($owner) ? 'inventory/stock/edit' : 'inventory/stock/new', $this->draft->ownerParams($owner));
    }

    private function hasNewMessage(string $type, array $before): bool
    {
        foreach ($this->messages->getMessages()->getItemsByType($type) as $message) {
            if (!in_array($message, $before, true)) {
                return true;
            }
        }

        return false;
    }
}
