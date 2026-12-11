<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Category;

use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * What the category editor's header says about the category: where it sits (the names of the categories above it),
 * how many products it holds, its storefront path, and whether it is off or kept out of the menu.
 */
class Header implements ArgumentInterface
{
    public function __construct(
        private readonly CollectionFactory $categories,
        private readonly TreeFacts $facts,
        private readonly Storefront $storefront,
        private readonly UrlInterface $urls
    ) {
    }

    /**
     * @param array<string, mixed> $form Model\Category\Form::prepare()
     * @return array{
     *     crumbs: list<array{id: int, name: string, url: string}>,
     *     count: int|null,
     *     urlPath: string|null,
     *     storefront: string|null,
     *     enabled: bool|null,
     *     inMenu: bool|null,
     *     catalogue: list<string>|null
     * }
     */
    public function describe(array $form): array
    {
        $id = (int) $form['id'];
        $store = (int) $form['store'];
        $path = (string) $form['path'];
        // A new category is not in the tree yet: its path is its parent's.
        $ids = array_values(array_filter(
            array_map('intval', explode('/', (string) ($form['parent']['path'] ?? $path))),
            static fn (int $ancestor): bool => $ancestor > Category::TREE_ROOT_ID && $ancestor !== $id
        ));
        if (!empty($form['parent']) && (int) $form['parent']['id'] > Category::TREE_ROOT_ID
            && !in_array((int) $form['parent']['id'], $ids, true)) {
            $ids[] = (int) $form['parent']['id'];
        }
        $location = $id > 0 && empty($form['parent']) ? $this->storefront->locate($id, $path, $store) : null;

        return [
            'crumbs' => $this->crumbs($ids, $store),
            'count' => $id > 0 && empty($form['parent']) && substr_count($path, '/') > 1 ? ($this->facts->counts([$id])[$id] ?? 0) : null,
            'urlPath' => $location ? '/' . ltrim($location['path'], '/') : null,
            'storefront' => $location ? $this->urls->getUrl(
                'hyva_admin_config/category/storefront',
                ['id' => $id, 'store' => $store]
            ) : null,
            'enabled' => $this->flag($form, 'is_active'),
            'inMenu' => $this->flag($form, 'include_in_menu'),
            // A root category is a catalogue: the header names the stores that use it instead of a product count.
            'catalogue' => $id > 0 && empty($form['parent']) && substr_count($path, '/') === 1
                ? $this->facts->storesUsing($id) : null,
        ];
    }

    /**
     * @param list<int> $ids
     * @return list<array{id: int, name: string, url: string}>
     */
    private function crumbs(array $ids, int $store): array
    {
        if (!$ids) {
            return [];
        }
        $collection = $this->categories->create()
            ->setStoreId($store)
            ->addAttributeToSelect('name')
            ->addFieldToFilter('entity_id', ['in' => $ids]);
        $names = [];
        foreach ($collection as $category) {
            $names[(int) $category->getId()] = (string) $category->getName();
        }
        $crumbs = [];
        foreach ($ids as $ancestor) {
            if (isset($names[$ancestor])) {
                $crumbs[] = [
                    'id' => $ancestor,
                    'name' => $names[$ancestor],
                    'url' => $this->urls->getUrl('catalog/category/edit', ['id' => $ancestor, 'store' => $store]),
                ];
            }
        }

        return $crumbs;
    }

    /**
     * @param array<string, mixed> $form
     */
    private function flag(array $form, string $scope): ?bool
    {
        foreach ($form['groups'] as $group) {
            foreach ($group['fields'] as $field) {
                if (($field['scope'] ?? $field['name']) === $scope) {
                    return (string) $field['value'] === '1';
                }
            }
        }

        return null;
    }
}
