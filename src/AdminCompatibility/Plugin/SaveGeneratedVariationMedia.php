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
use Hyva\AdminCompatibility\Model\Product\ConfigurableLinks;
use Hyva\AdminCompatibility\Model\Product\SaveRequest\NativeSaveRequest;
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
        private readonly RedirectFactory $redirects,
        private readonly NativeSaveRequest $nativeRequest
    ) {
    }

    public function aroundExecute(Save $subject, callable $proceed): mixed
    {
        $request = $this->nativeRequest;
        $post = $request instanceof Http ? $request->getPostValue() : [];
        if (!isset($post[VariationMediaStage::FIELD])) {
            return $proceed();
        }
        $reference = $post[VariationMediaStage::FIELD];
        $id = (int) $request->getUserParam('id');
        $type = $request->getParam('type');
        // A saved Configurable product adds variations next to its linked ones; the links proof is checked later.
        $expansion = $id && $type === Configurable::TYPE_CODE;
        $set = (int) $request->getUserParam('set');
        $matrix = $post[Configurations::MATRIX] ?? null;
        $rows = is_string($matrix) ? json_decode($matrix, true) : null;
        $rows = $expansion ? $this->newRows($rows, $post[Configurations::ASSOCIATED] ?? null) : $rows;
        if (!is_string($reference) || strlen($reference) > 512
            || (int) $request->getParam('id') !== $id || (int) $request->getParam('store') || !$set
            || !in_array($type, $id ? [Type::TYPE_SIMPLE, Type::TYPE_VIRTUAL, Configurable::TYPE_CODE] : [Configurable::TYPE_CODE], true)
            || !$this->inventoryMode->execute()
            || ($id && !$expansion && !is_string($post[ConfigurableConversion::PROOF] ?? null))
            || ($expansion && (!is_string($post[ConfigurableLinks::PROOF] ?? null) || isset($post[ConfigurableConversion::PROOF])))
            || ($post['product']['attribute_set_id'] ?? null) !== (string) $set
            || ($post['new-variations-attribute-set-id'] ?? null) !== (string) $set
            || (!$expansion && ($post['associated_product_ids_serialized'] ?? null) !== '[]')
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

    /**
     * The generated rows of a saved product's matrix. Every linked variation must be listed once, first, in the order
     * of the associated IDs: unchanged (expansion), or as Magento's wizard lists the variants it keeps (Edit
     * configurations: the full row, marked changed). Edit configurations may keep none of them.
     */
    private function newRows(mixed $rows, mixed $associated): ?array
    {
        $ids = is_string($associated) ? json_decode($associated, true, 2) : null;
        if (!is_array($rows) || !array_is_list($rows) || !is_array($ids) || !array_is_list($ids)) {
            return null;
        }
        $linked = array_slice($rows, 0, count($ids));
        foreach ($ids as $index => $id) {
            $row = $linked[$index] ?? null;
            $kept = is_string($id) && ctype_digit($id) && is_array($row) && ($row['id'] ?? null) === $id
                && ($row['newProduct'] ?? 0) === 0 && ($row['was_changed'] ?? null) === true;
            if (!$kept && (!is_int($id) || $row !== ['id' => $id, 'newProduct' => 0, 'was_changed' => false])) {
                return null;
            }
        }
        return array_slice($rows, count($ids));
    }

    private function reject(int $set, int $id): mixed
    {
        $this->messages->addErrorMessage(__('A variation image could not be verified. Create the configurations again and reselect the images.'));
        $redirect = $this->redirects->create();
        return $id ? $redirect->setPath('catalog/product/edit', ['id' => $id])
            : $redirect->setPath('catalog/product/new', ['set' => $set, 'type' => Configurable::TYPE_CODE]);
    }
}
