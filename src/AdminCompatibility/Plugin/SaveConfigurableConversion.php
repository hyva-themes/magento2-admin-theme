<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Product\ConfigurableConversion;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Controller\Adminhtml\Product\Save;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Type;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\InventoryCatalogApi\Model\IsSingleSourceModeInterface;

class SaveConfigurableConversion
{
    public function __construct(
        private readonly Http $request,
        private readonly ProductRepositoryInterface $products,
        private readonly ConfigurableConversion $conversion,
        private readonly IsSingleSourceModeInterface $inventoryMode,
        private readonly LockManagerInterface $locks,
        private readonly ManagerInterface $messages,
        private readonly RedirectFactory $redirects
    ) {
    }

    public function aroundExecute(Save $subject, callable $proceed): mixed
    {
        $post = $this->request->getPostValue();
        if (!isset($post[ConfigurableConversion::PROOF])) {
            return $proceed();
        }

        $id = (int) $this->request->getUserParam('id');
        $set = (int) $this->request->getUserParam('set');
        $proof = $post[ConfigurableConversion::PROOF];
        $lock = ConfigurableConversion::PROOF . '_' . $id;
        if (!$id || !$set || (int) $this->request->getParam('id') !== $id || (int) $this->request->getParam('store')
            || !in_array($this->request->getParam('type'), [Type::TYPE_SIMPLE, Type::TYPE_VIRTUAL], true) || !is_string($proof)
            || !$this->inventoryMode->execute() || !$this->locks->lock($lock, 0)
        ) {
            return $this->reject($id);
        }
        try {
            try {
                $product = $this->products->getById($id, true, 0, true);
            } catch (NoSuchEntityException) {
                return $this->reject(0);
            }
            if (!$product instanceof Product || (int) $product->getAttributeSetId() !== $set
                || $product->getTypeId() !== $this->request->getParam('type')
                || !$this->conversion->matches($product, $proof, $post)
            ) {
                return $this->reject($id);
            }
            return $proceed();
        } finally {
            $this->locks->unlock($lock);
        }
    }

    private function reject(int $id): mixed
    {
        $this->messages->addErrorMessage(__('The product changed or cannot be converted. Review its current details before trying again.'));
        return $id ? $this->redirects->create()->setPath('catalog/product/edit', ['id' => $id])
            : $this->redirects->create()->setPath('catalog/product/index');
    }
}
