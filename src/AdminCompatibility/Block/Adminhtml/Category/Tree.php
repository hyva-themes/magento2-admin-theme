<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Block\Adminhtml\Category;

use Magento\Catalog\Block\Adminhtml\Category\Tree as CategoryTree;
use Magento\Catalog\Model\Category;

class Tree extends CategoryTree
{
    private const INITIAL_DEPTH = 3;
    private bool $loadingBranch = false;

    protected function _construct(): void
    {
        parent::_construct();
        $this->_withProductCount = false;
    }

    public function buildNodeName($node): string
    {
        return (string) $node->getName();
    }

    public function getNavigation(): array
    {
        $root = $this->getRoot(null, $this->isFullTreeRequest() ? 0 : self::INITIAL_DEPTH);
        if (!$root) {
            return [];
        }

        $node = $this->_getNodeJson($root);
        if ((int) $root->getId() === Category::TREE_ROOT_ID) {
            return $node['children'] ?? [];
        }

        $node['allowDrag'] = false;
        $node['expanded'] = true;
        return [$node];
    }

    public function getNavigationBranch(): array
    {
        $this->loadingBranch = true;
        $category = $this->getCategory();
        if (!$category instanceof Category) {
            return [];
        }

        return $this->_getNodeJson($this->getNode($category, 1))['children'] ?? [];
    }

    public function isFullTreeRequest(): bool
    {
        return $this->getRequest()->getFullActionName() === 'hyva_admin_config_category_branch'
            && $this->getRequest()->getParam('tree_all') === '1';
    }

    public function getFullTreeUrl(): string
    {
        $store = $this->getStore();
        return $this->getUrl('hyva_admin_config/category/branch', [
            'id' => $this->getCategoryId() ?: ($store->getRootCategoryId() ?: Category::TREE_ROOT_ID),
            'store' => (int) $store->getId(),
            'tree_move' => (int) $this->canMoveNodes(),
            'tree_all' => 1,
        ]);
    }

    protected function _getNodeJson($node, $level = 0): array
    {
        $item = parent::_getNodeJson($node, $level);
        if (isset($item['children']) && !$item['children'] && !$this->isFullTreeRequest()
            && ($this->loadingBranch || substr_count((string) $item['path'], '/') > self::INITIAL_DEPTH)
        ) {
            $item['childrenUrl'] = $this->getUrl('hyva_admin_config/category/branch', [
                'id' => $item['id'],
                'store' => $item['store'],
                'tree_move' => (int) $this->canMoveNodes(),
            ]);
        }

        return $item;
    }

    public function canMoveNodes(): bool
    {
        $category = $this->getCategory();
        return $category instanceof Category && (int) $category->getId() > 0 && !$category->isReadonly()
            && (!($this->loadingBranch || $this->isFullTreeRequest())
                || $this->getRequest()->getParam('tree_move') === '1');
    }

    public function canMoveCategory(Category $category): bool
    {
        $node = $this->getNode($category, 1);
        return $node && $this->_isCategoryMoveable($node);
    }

    public function getNodeUrl(int $id): string
    {
        return $this->getUrl('catalog/category/edit', [
            'id' => $id,
            'store' => (int) $this->getStore()->getId(),
        ]);
    }

    public function getAddUrl(bool $root): string
    {
        return $this->getUrl('catalog/category/add', [
            'parent' => $root ? Category::TREE_ROOT_ID : (int) $this->getCategoryId(),
            'store' => 0,
        ]);
    }
}
