<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Block;

use Magento\Backend\Block\Menu as BackendMenu;
use Magento\Backend\Model\Menu as MenuModel;
use Magento\Backend\Model\Menu\Item;

class Menu extends BackendMenu
{
    public function getCacheLifetime(): ?int
    {
        return null;
    }

    public function getNavigation(): array
    {
        $current = $this->getActiveItemModel();

        return $this->getItems($this->getMenuModel(), $current ? $current->getId() : null);
    }

    /** @return Item[] */
    public function getDestinations(array $ids): array
    {
        $menu = $this->getMenuModel();
        $destinations = [];
        foreach ($ids as $id) {
            $item = $menu->get($id);
            if (!$item || !$item->getAction()) {
                continue;
            }
            foreach ([$item, ...$menu->getParentItems($id)] as $ancestor) {
                if ($ancestor->isDisabled() || !$ancestor->isAllowed()) {
                    continue 2;
                }
            }
            $destinations[] = $item;
        }

        return $destinations;
    }

    private function getItems(MenuModel $menu, ?string $currentId): array
    {
        $items = [];

        /** @var Item $item */
        foreach ($this->_getMenuIterator($menu) as $item) {
            $children = $item->hasChildren() ? $this->getItems($item->getChildren(), $currentId) : [];
            $url = $item->getUrl();
            if ($url === '#' && !$children) {
                continue;
            }

            $current = $item->getId() === $currentId;
            $items[] = [
                'item' => $item,
                'url' => $url,
                'children' => $children,
                'current' => $current,
                'active' => $current || in_array(true, array_column($children, 'active'), true),
            ];
        }

        return $items;
    }
}
