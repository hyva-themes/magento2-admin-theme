<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Product\Configurations;
use Hyva\AdminCompatibility\Model\Product\ConfigurableConversion;
use Hyva\AdminCompatibility\Model\Product\VariationMediaStage;
use Magento\Catalog\Controller\Adminhtml\Product\Save;
use Magento\Catalog\Model\Product\Type;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\InventoryCatalogApi\Model\IsSingleSourceModeInterface;

class SaveGeneratedVariationMedia
{
    public function __construct(
        private readonly VariationMediaStage $media,
        private readonly IsSingleSourceModeInterface $inventoryMode,
        private readonly LockManagerInterface $locks,
        private readonly ManagerInterface $messages,
        private readonly RedirectFactory $redirects
    ) {
    }

    public function aroundExecute(Save $subject, callable $proceed): mixed
    {
        $request = $subject->getRequest();
        $post = $request instanceof Http ? $request->getPostValue() : [];
        if (!isset($post[VariationMediaStage::FIELD])) {
            return $proceed();
        }
        $reference = $post[VariationMediaStage::FIELD];
        $id = (int) $request->getUserParam('id');
        $type = $id ? Type::TYPE_SIMPLE : Configurable::TYPE_CODE;
        $set = (int) $request->getUserParam('set');
        $matrix = $post[Configurations::MATRIX] ?? null;
        $rows = is_string($matrix) ? json_decode($matrix, true) : null;
        if (!is_string($reference) || strlen($reference) > 512
            || (int) $request->getParam('id') !== $id || (int) $request->getParam('store') || !$set
            || $request->getParam('type') !== $type || !$this->inventoryMode->execute()
            || ($id && !is_string($post[ConfigurableConversion::PROOF] ?? null))
            || ($post['product']['attribute_set_id'] ?? null) !== (string) $set
            || ($post['new-variations-attribute-set-id'] ?? null) !== (string) $set
            || ($post['associated_product_ids_serialized'] ?? null) !== '[]'
            || !empty($post['configurations']) || isset($post['product']['entity_id']) || !is_array($rows)
        ) {
            return $this->reject($set, $id);
        }
        $lock = VariationMediaStage::FIELD . '_' . substr(hash('sha256', $reference), 0, 32);
        if (!$this->locks->lock($lock, 0)) {
            return $this->reject($set, $id);
        }
        try {
            return $this->media->claim($reference, $set, $rows, $id) ? $proceed() : $this->reject($set, $id);
        } finally {
            $this->locks->unlock($lock);
        }
    }

    private function reject(int $set, int $id): mixed
    {
        $this->messages->addErrorMessage(__('A variation image could not be verified. Create the configurations again and reselect the images.'));
        $redirect = $this->redirects->create();
        return $id ? $redirect->setPath('catalog/product/edit', ['id' => $id])
            : $redirect->setPath('catalog/product/new', ['set' => $set, 'type' => Configurable::TYPE_CODE]);
    }
}
