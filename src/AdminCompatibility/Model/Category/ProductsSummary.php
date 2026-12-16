<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Category;

use Magento\Catalog\Helper\Image;
use Magento\Catalog\Model\Config as CatalogConfig;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * The "In this category" summary on the category editor: how many products the category holds, how many of them
 * shoppers can see in the category (enabled and visible in the catalog), how many they cannot, the order the list
 * uses, and the first few products as thumbnails. Counts come from two queries, whatever the category's size.
 */
class ProductsSummary implements ArgumentInterface
{
    private const THUMBNAILS = 4;

    /**
     * @param ResourceConnection $resource
     * @param CollectionFactory $products
     * @param Visibility $visibility
     * @param Image $images
     * @param CatalogConfig $catalogConfig
     * @param ScopeConfigInterface $config
     */
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly CollectionFactory $products,
        private readonly Visibility $visibility,
        private readonly Image $images,
        private readonly CatalogConfig $catalogConfig,
        private readonly ScopeConfigInterface $config
    ) {
    }

    /**
     * Count the category's products, shown and hidden, with its sort order and first thumbnails.
     *
     * @param array $form Model\Category\Form::prepare()
     * @return array{
     *     total: int,
     *     shown: int,
     *     hidden: int,
     *     order: string,
     *     thumbnails: list<array{name: string, url: string}>
     * }|null null for a new category
     */
    public function describe(array $form): ?array
    {
        $id = (int) $form['id'];
        if ($id <= 0 || !empty($form['parent'])) {
            return null;
        }
        $store = (int) $form['store'];
        $connection = $this->resource->getConnection();
        $total = (int) $connection->fetchOne(
            $connection->select()
                ->from($this->resource->getTableName('catalog_category_product'), ['COUNT(*)'])
                ->where('category_id = ?', $id)
        );
        $shown = 0;
        $thumbnails = [];
        if ($total > 0) {
            $collection = $this->collection($id, $store)
                ->addAttributeToFilter('status', Status::STATUS_ENABLED)
                ->addAttributeToFilter('visibility', ['in' => $this->visibility->getVisibleInCatalogIds()]);
            $shown = (int) $collection->getSize();
            $first = $this->collection($id, $store)
                ->addAttributeToSelect(['name', 'small_image', 'thumbnail'])
                ->setPageSize(self::THUMBNAILS)
                ->setCurPage(1);
            foreach ($first as $product) {
                $thumbnails[] = [
                    'name' => (string) $product->getName(),
                    'url' => $this->images->init($product, 'product_listing_thumbnail')->getUrl(),
                ];
            }
        }

        // With none of its own, the products of its subcategories (what an anchor category shows on the storefront).
        $inside = 0;
        if ($total === 0 && !empty($form['childrenCount']) && !empty($form['path'])) {
            $inside = (int) $connection->fetchOne(
                $connection->select()
                    ->from(
                        ['link' => $this->resource->getTableName('catalog_category_product')],
                        ['COUNT(DISTINCT link.product_id)']
                    )
                    ->join(
                        ['category' => $this->resource->getTableName('catalog_category_entity')],
                        'category.entity_id = link.category_id',
                        []
                    )
                    ->where('category.path LIKE ?', $form['path'] . '/%')
            );
        }

        return [
            'total' => $total,
            'inside' => $inside,
            'shown' => $shown,
            'hidden' => max(0, $total - $shown),
            'order' => $this->order($form, $store),
            'orderLabels' => $this->orderLabels($store),
            'thumbnails' => $thumbnails,
        ];
    }

    /**
     * Images of the category's products to offer as its image: the first products shoppers see that have one.
     * "content" is the image's path under the media URL's path, as the Media Gallery inserts it, so it saves the same
     * way as a gallery pick.
     *
     * @param array $form Model\Category\Form::prepare()
     * @param string $mediaUrl the store's media base URL
     * @return list<array{name: string, url: string, thumbnail: string, content: string, product: string}>
     */
    public function suggestions(array $form, string $mediaUrl): array
    {
        $id = (int) $form['id'];
        if ($id <= 0 || !empty($form['parent'])) {
            return [];
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction -- Read components of the configured store URL.
        $base = rtrim((string) parse_url($mediaUrl, PHP_URL_PATH), '/') . '/catalog/product';
        $collection = $this->collection($id, (int) $form['store'])
            ->addAttributeToSelect(['name', 'image'])
            ->addAttributeToFilter('status', Status::STATUS_ENABLED)
            ->addAttributeToFilter('visibility', ['in' => $this->visibility->getVisibleInCatalogIds()])
            ->addAttributeToFilter('image', ['nin' => ['', 'no_selection']])
            ->setPageSize(self::THUMBNAILS)
            ->setCurPage(1);
        $suggestions = [];
        foreach ($collection as $product) {
            $file = '/' . ltrim((string) $product->getData('image'), '/');
            if ($file === '/' || str_contains($file, '..')) {
                continue;
            }
            $suggestions[] = [
                'name' => substr($file, strrpos($file, '/') + 1),
                'url' => rtrim($mediaUrl, '/') . '/catalog/product' . $file,
                'thumbnail' => $this->images->init($product, 'product_listing_thumbnail')
                    ->setImageFile($file)
                    ->getUrl(),
                'content' => $base . $file,
                'product' => (string) $product->getName(),
            ];
        }

        return $suggestions;
    }

    /**
     * Start a product collection of the category's own products in the store, in the category's position order.
     *
     * @param int $id
     * @param int $store
     * @return Collection
     */
    private function collection(int $id, int $store): Collection
    {
        $collection = $this->products->create();
        $collection->setStoreId($store);
        $collection->joinField(
            'category_position',
            $this->resource->getTableName('catalog_category_product'),
            'position',
            'product_id = entity_id',
            ['category_id' => $id],
            'inner'
        );
        $collection->setOrder('category_position', 'ASC')->setOrder('entity_id', 'ASC');

        return $collection;
    }

    /**
     * The order the category lists its products in: its own default sort, or the store's.
     *
     * @param array $form
     * @param int $store
     * @return string
     */
    private function order(array $form, int $store): string
    {
        $value = '';
        foreach ($form['groups'] as $group) {
            foreach ($group['fields'] as $field) {
                if (($field['scope'] ?? '') === 'default_sort_by') {
                    $value = empty($field['inherit']['checked'])
                        || !str_starts_with((string) $field['inherit']['name'], 'use_config')
                        ? (string) $field['value'] : '';
                }
            }
        }

        return $value === '' ? $this->orderLabels($store)['config'] : $this->sortLabel($value);
    }

    /**
     * Get the sort labels the Order figure needs to follow the sort field before saving.
     *
     * What category.js needs to keep the Order figure in step with the Default Product Listing Sort By field before
     * the category is saved: the label of each sort, of manual order and of the configured default.
     *
     * @param int $store
     * @return array{options: array<string, string>, manual: string, config: string, aria: string}
     */
    private function orderLabels(int $store): array
    {
        $config = (string) $this->config->getValue(
            CatalogConfig::XML_PATH_LIST_DEFAULT_SORT_BY,
            $store > 0 ? ScopeInterface::SCOPE_STORE : 'default',
            $store > 0 ? $store : null
        );
        $options = [];
        foreach ($this->catalogConfig->getAttributeUsedForSortByArray() as $code => $label) {
            $options[(string) $code] = (string) $label;
        }

        return [
            'options' => $options,
            'manual' => (string) __('Manual'),
            'config' => $this->sortLabel($config),
            'aria' => (string) __('%1 order. Open Manage products', '%1'),
        ];
    }

    /**
     * Get the label of a sort attribute, "Manual" for position or none.
     *
     * @param string $value
     * @return string
     */
    private function sortLabel(string $value): string
    {
        if ($value === '' || $value === 'position') {
            return (string) __('Manual');
        }
        $options = $this->catalogConfig->getAttributeUsedForSortByArray();

        return (string) ($options[$value] ?? $value);
    }
}
