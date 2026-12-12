<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Product\ConfigurableLinks;
use Hyva\AdminCompatibility\Model\Product\ConfigurableSourceQuantities;
use Hyva\AdminCompatibility\Model\Product\ConfigurableVariantValues;
use Hyva\AdminCompatibility\Model\Product\Configurations;
use Hyva\AdminCompatibility\Model\Product\GeneratedVariationSources;
use Hyva\AdminCompatibility\Model\Product\SaveRequest\NativeSaveRequest;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Controller\Adminhtml\Product\Save;
use Magento\Catalog\Model\Product;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Event\Observer;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\InventoryConfigurableProductAdminUi\Observer\ProcessSourceItemsObserver;

class SaveConfigurableVariantValues
{
    private ?array $sourceDraft = null;

    public function __construct(
        private readonly ConfigurableVariantValues $values,
        private readonly ProductRepositoryInterface $products,
        private readonly LockManagerInterface $locks,
        private readonly ManagerInterface $messages,
        private readonly RedirectFactory $redirects,
        private readonly ConfigurableSourceQuantities $sources,
        private readonly ConfigurableLinks $links,
        private readonly NativeSaveRequest $nativeRequest
    ) {
    }

    public function aroundExecute(
        Save|ProcessSourceItemsObserver $subject,
        callable $proceed,
        ?Observer $observer = null
    ): mixed {
        if ($subject instanceof ProcessSourceItemsObserver) {
            return $this->saveSourceQuantities($proceed, $observer);
        }
        $request = $this->nativeRequest;
        $post = $request instanceof Http ? $request->getPostValue() : [];
        $changesValues = isset($post[ConfigurableVariantValues::PROOF]);
        $changesSources = isset($post[ConfigurableSourceQuantities::FIELD]);
        // Generated variations already check the saved links under the same lock.
        $checksLinks = array_key_exists(ConfigurableLinks::PROOF, $post) && !isset($post[GeneratedVariationSources::PROOF]);
        if (!$changesValues && !$changesSources && !$checksLinks) {
            return $proceed();
        }
        $id = (int) $request->getUserParam('id');
        $lock = Configurations::SAVE_LOCK_PREFIX . $id;
        if (!$id || (int) $request->getParam('id') !== $id || (int) $request->getParam('store')
            || $request->getParam('type') !== Configurable::TYPE_CODE || !$this->locks->lock($lock, 0)
        ) {
            return $this->reject($id, $checksLinks && !$changesValues && !$changesSources);
        }

        try {
            try {
                $parent = $this->products->getById($id, true, 0, true);
                if (!$parent instanceof Product
                    || $request->getParam(Configurations::MATRIX) !== ($post[Configurations::MATRIX] ?? null)
                    || $request->getParam(Configurations::ASSOCIATED) !== ($post[Configurations::ASSOCIATED] ?? null)
                ) {
                    return $this->reject($id, $checksLinks);
                }
                if ($checksLinks && !$this->links->matches($parent, $post)) {
                    return $this->reject($id, true);
                }
                if ($changesValues && !$this->values->matches($parent, $post)) {
                    return $this->reject($id);
                }
                if ($changesSources) {
                    $this->sourceDraft = $this->sources->prepareSave($parent, $post);
                    if ($this->sourceDraft === null) {
                        return $this->reject($id);
                    }
                }
            } catch (NoSuchEntityException) {
                return $this->reject($id, $checksLinks);
            }
            return $proceed();
        } finally {
            $this->sourceDraft = null;
            $this->locks->unlock($lock);
        }
    }

    private function saveSourceQuantities(callable $proceed, Observer $observer): mixed
    {
        $product = $observer->getEvent()->getProduct();
        $controller = $observer->getEvent()->getController();
        if ($this->sourceDraft === null || !$product instanceof Product || !$controller instanceof Save) {
            return $proceed($observer);
        }
        $draft = $this->sourceDraft;
        $this->sourceDraft = null;
        if (!empty($draft['removals']) || !empty($draft['assignments'])) {
            try {
                $applied = $this->sources->applyMembershipChanges($product, $draft);
            } catch (NoSuchEntityException) {
                $applied = false;
            }
            if (!$applied) {
                $this->warnSourceChanged();
            }
            return $proceed($observer);
        }
        try {
            $matrix = $this->sources->observerMatrix($product, $draft);
        } catch (NoSuchEntityException) {
            $matrix = null;
        }
        if ($matrix === null) {
            $this->warnSourceChanged();
            return $proceed($observer);
        }

        $request = $controller->getRequest();
        $original = $request->getParam(Configurations::MATRIX);
        // Magento applies source quantities by the saved association index.
        $request->setParam(Configurations::MATRIX, json_encode($matrix, JSON_THROW_ON_ERROR));
        try {
            return $proceed($observer);
        } finally {
            $request->setParam(Configurations::MATRIX, $original);
        }
    }

    private function warnSourceChanged(): void
    {
        $this->messages->addWarningMessage(__('Sources changed before they could be saved. Review the variation and try again.'));
    }

    private function reject(int $id, bool $linksChanged = false): mixed
    {
        $this->messages->addErrorMessage($linksChanged
            ? __('The linked variations changed. Review the current links before saving.')
            : __('A variation changed. Review its current values and try again.'));
        $redirect = $this->redirects->create();
        return $id ? $redirect->setPath('catalog/product/edit', ['id' => $id]) : $redirect->setPath('catalog/product/index');
    }
}
