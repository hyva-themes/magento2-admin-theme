<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Block\Adminhtml\Category\Tree;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\ResourceModel\Category as CategoryResource;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\LayoutFactory;

class ValidateCategoryMove
{
    public function __construct(
        private readonly Http $request,
        private readonly LayoutFactory $layouts,
        private readonly CurrentTheme $currentTheme
    ) {
    }

    public function beforeChangeParent(
        CategoryResource $resource,
        Category $category,
        Category $parent,
        $afterCategoryId = null
    ): void {
        if ($this->request->getFullActionName() !== 'catalog_category_move' || !$this->currentTheme->isSwitchedOn()) {
            return;
        }

        $id = (int) $category->getId();
        $parentId = (int) $parent->getId();
        $previousParent = (int) $category->getParentId();
        $afterId = $this->isFirstPosition($afterCategoryId) ? 0 : $this->readId($afterCategoryId);
        $expected = $this->request->getPostValue('paid');
        if ($id <= Category::TREE_ROOT_ID || !$parentId || $id === $parentId || $id === $afterId || $afterId === null
            || $category->isReadonly() || $parent->isReadonly() || $resource->isForbiddenToDelete($id)
            || ($expected !== null && $expected !== '#' && $this->readId($expected) !== $previousParent)
            || ($expected === '#' && $previousParent !== Category::TREE_ROOT_ID)
        ) {
            throw new LocalizedException(__('This category cannot be moved to the selected position.'));
        }

        $ids = array_unique(array_filter([$id, $parentId, $previousParent, $afterId]));
        $connection = $resource->getConnection();
        $select = $connection->select()->from($resource->getEntityTable(), ['entity_id', 'parent_id', 'position', 'path'])
            ->where('entity_id IN (?)', $ids)->order('entity_id ASC')->forUpdate();
        $nodes = $connection->fetchAssoc($select);
        if ((int) ($nodes[$id]['parent_id'] ?? 0) !== $previousParent
            || (int) ($nodes[$id]['position'] ?? 0) !== (int) $category->getPosition()
            || ($nodes[$id]['path'] ?? null) !== $category->getPath()
            || ($nodes[$parentId]['path'] ?? null) !== $parent->getPath()
            || !isset($nodes[$previousParent])
            || ($afterId && (int) ($nodes[$afterId]['parent_id'] ?? 0) !== $parentId)
        ) {
            throw new LocalizedException(__('The category tree changed. Check the target position and try again.'));
        }
        $parentPath = explode('/', $nodes[$parentId]['path']);
        if (in_array((string) $id, $parentPath, true)
            || ($category->getStoreId() && !in_array((string) $category->getStore()->getRootCategoryId(), $parentPath, true))
        ) {
            throw new LocalizedException(__('This category cannot be moved to the selected parent.'));
        }

        $tree = $this->layouts->create()->createBlock(Tree::class);
        if (!$tree instanceof Tree || !$tree->canMoveCategory($category) || !$tree->canMoveCategory($parent)) {
            throw new LocalizedException(__('You cannot move this category to the selected position.'));
        }
    }

    private function isFirstPosition(mixed $value): bool
    {
        return in_array($value, [null, false, '', 0, '0', 'undefined'], true);
    }

    private function readId(mixed $value): ?int
    {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/\A[1-9][0-9]{0,9}\z/', (string) $value)) {
            return null;
        }
        return (int) $value;
    }
}
