<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Product\Configurations;
use Hyva\AdminCompatibility\Model\Product\GeneratedVariationSources;
use Hyva\AdminCompatibility\Model\Product\SaveRequest\NativeSaveRequest;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Controller\Adminhtml\Product\Save;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ProductFactory;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Message\ManagerInterface;

class SaveGeneratedVariationSources
{
    public function __construct(
        private readonly GeneratedVariationSources $sources,
        private readonly ProductFactory $products,
        private readonly ManagerInterface $messages,
        private readonly RedirectFactory $redirects,
        private readonly ProductRepositoryInterface $existingProducts,
        private readonly LockManagerInterface $locks,
        private readonly NativeSaveRequest $nativeRequest
    ) {
    }

    public function aroundExecute(Save $subject, callable $proceed): mixed
    {
        $request = $this->nativeRequest;
        $post = $request instanceof Http ? $request->getPostValue() : [];
        if (!array_key_exists(GeneratedVariationSources::PROOF, $post)) {
            return $proceed();
        }
        $id = (int) $request->getUserParam('id');
        $set = (int) $request->getUserParam('set');
        $proof = $post[GeneratedVariationSources::PROOF];
        $lock = Configurations::SAVE_LOCK_PREFIX . $id;
        if ((int) $request->getParam('id') !== $id || (int) $request->getParam('store')
            || $set <= 0 || (int) $request->getParam('set') !== $set || $request->getParam('type') !== Configurable::TYPE_CODE
            || !is_string($proof) || $request->getParam(Configurations::MATRIX) !== ($post[Configurations::MATRIX] ?? null)
            || $request->getParam(Configurations::ASSOCIATED) !== ($post[Configurations::ASSOCIATED] ?? null)
            || $request->getParam('attributes') !== ($post['attributes'] ?? null) || ($id && !$this->locks->lock($lock, 0))
        ) {
            return $this->reject($id, $set);
        }

        try {
            try {
                $product = $id ? $this->existingProducts->getById($id, true, 0, true)
                    : $this->products->create()->setTypeId(Configurable::TYPE_CODE)->setAttributeSetId($set)->setStoreId(0);
            } catch (NoSuchEntityException) {
                return $this->reject(0, 0);
            }
            return $product instanceof Product && (int) $product->getAttributeSetId() === $set
                && $this->sources->matches($product, $proof, $post) ? $proceed() : $this->reject($id, $set);
        } finally {
            if ($id) {
                $this->locks->unlock($lock);
            }
        }
    }

    private function reject(int $id, int $set): mixed
    {
        $this->messages->addErrorMessage(__('The variation attributes or inventory sources changed. Review the configurations before saving.'));
        $redirect = $this->redirects->create();
        if ($id) {
            return $redirect->setPath('catalog/product/edit', ['id' => $id]);
        }
        return $set > 0 ? $redirect->setPath('catalog/product/new', ['set' => $set, 'type' => Configurable::TYPE_CODE])
            : $redirect->setPath('catalog/product/index');
    }
}
