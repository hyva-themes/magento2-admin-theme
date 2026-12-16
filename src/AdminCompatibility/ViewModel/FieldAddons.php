<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Magento\Catalog\Model\Category;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Registry;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Throwable;

/**
 * The addons a record field shows joined to its input (input group): Magento's own addbefore/addafter (the currency
 * of a price, the weight unit) and, for the URL key of a product or category, the storefront address it sits under.
 */
class FieldAddons implements ArgumentInterface
{
    private const UNITS = ['kgs' => 'kg', 'lbs' => 'lb'];

    /** @var array<string, array{site: string, prefix: string, suffix: string}|null> */
    private array $urls = [];

    public function __construct(
        private readonly RequestInterface $request,
        private readonly Registry $registry,
        private readonly StoreManagerInterface $stores,
        private readonly ScopeConfigInterface $config
    ) {
    }

    /**
     * @param array<string, mixed> $field
     * @return array{before: string, after: string}
     */
    public function addons(array $field): array
    {
        $before = trim((string) ($field['addBefore'] ?? ''));
        $after = trim((string) ($field['addAfter'] ?? ''));
        $after = self::UNITS[strtolower($after)] ?? $after;
        if ($before === '' && ($url = $this->url($field))) {
            $before = $url['prefix'];
        }

        return ['before' => $before, 'after' => $after];
    }

    /**
     * Where a URL key lands: the storefront address before it (host and parent path) and the suffix after it.
     *
     * @param array<string, mixed> $field
     * @return array{site: string, prefix: string, suffix: string}|null
     */
    public function url(array $field): ?array
    {
        if (($field['scope'] ?? '') !== 'url_key' || !in_array($field['type'] ?? '', ['input', 'text'], true)) {
            return null;
        }
        $kind = str_starts_with((string) ($field['name'] ?? ''), 'product[') ? 'product' : 'category';
        if ($kind === 'category' && !$this->registry->registry('current_category') instanceof Category) {
            return null;
        }

        return array_key_exists($kind, $this->urls) ? $this->urls[$kind] : ($this->urls[$kind] = $this->resolve($kind));
    }

    /**
     * What the search result preview shows above the title for a record's meta fields: the storefront host and the
     * path in front of the URL key, as segments ("next.test › living-room › seating").
     *
     * @param array<string, mixed> $field the record's meta description field
     * @return array{site: string, path: string[], suffix: string}
     */
    public function preview(array $field): array
    {
        $kind = str_starts_with((string) ($field['name'] ?? ''), 'product[') ? 'product' : 'category';
        $url = $this->url(['scope' => 'url_key', 'type' => 'input', 'name' => $kind === 'product' ? 'product[url_key]' : 'url_key']);
        if ($url === null) {
            try {
                $store = $this->store();
                // phpcs:ignore Magento2.Functions.DiscouragedFunction -- Read components of the configured store URL.
                $host = (string) (parse_url((string) $store?->getBaseUrl(UrlInterface::URL_TYPE_LINK), PHP_URL_HOST) ?? '');
            } catch (Throwable) {
                $host = '';
            }

            return ['site' => $host, 'path' => [], 'suffix' => ''];
        }
        $segments = array_values(array_filter(explode('/', $url['prefix']), 'strlen'));

        return ['site' => (string) array_shift($segments), 'path' => $segments, 'suffix' => $url['suffix']];
    }

    /**
     * @return array{site: string, prefix: string, suffix: string}|null
     */
    private function resolve(string $kind): ?array
    {
        try {
            $store = $this->store();
            if (!$store) {
                return null;
            }
            $base = (string) $store->getBaseUrl(UrlInterface::URL_TYPE_LINK);
            // phpcs:ignore Magento2.Functions.DiscouragedFunction -- Read components of the configured store URL.
            $parts = parse_url($base) ?: [];
            $address = ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '')
                . rtrim($parts['path'] ?? '', '/') . '/';
            $suffix = (string) $this->config->getValue(
                $kind === 'product' ? 'catalog/seo/product_url_suffix' : 'catalog/seo/category_url_suffix',
                ScopeInterface::SCOPE_STORE,
                (int) $store->getId()
            );
            $path = '';
            $category = $kind === 'category' ? $this->registry->registry('current_category') : null;
            // A new category (catalog/category/add/parent/4) sits under the parent it is added to.
            $parentId = (int) $this->request->getParam('parent');
            $parent = match (true) {
                !$category instanceof Category => null,
                (bool) $category->getId() => (int) $category->getLevel() > 2 ? $category->getParentCategory() : null,
                $parentId > Category::TREE_ROOT_ID => (clone $category)->setParentId($parentId)->getParentCategory(),
                default => null,
            };
            if ($parent instanceof Category && (int) $parent->getLevel() >= 2) {
                $path = trim((string) $parent->getData('url_path'), '/');
                $path = $path === '' ? '' : $path . '/';
            }

            return ['site' => (string) ($parts['host'] ?? ''), 'prefix' => $address . $path, 'suffix' => $suffix];
        } catch (Throwable) {
            return null;
        }
    }

    private function store(): ?StoreInterface
    {
        $id = (int) $this->request->getParam('store', 0);
        if ($id > 0) {
            return $this->stores->getStore($id);
        }

        return $this->stores->getDefaultStoreView();
    }
}
