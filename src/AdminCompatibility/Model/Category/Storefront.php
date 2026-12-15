<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Category;

use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use Magento\UrlRewrite\Service\V1\Data\UrlRewrite;

/**
 * Where a category lives on the storefront: its request path (from Magento's URL rewrites) and the full address in
 * the store view being edited, or at the default scope in the first store view whose store uses the category's
 * catalogue. Roots are catalogues, never pages, so they have no address.
 */
class Storefront
{
    public function __construct(
        private readonly StoreManagerInterface $stores,
        private readonly UrlFinderInterface $urls
    ) {
    }

    /**
     * @return array{path: string, url: string, base: string}|null
     */
    public function locate(int $id, string $path, int $store): ?array
    {
        $ids = array_map('intval', explode('/', $path));
        if ($id <= 0 || count($ids) < 3) {
            return null;
        }
        $view = $this->view($ids[1], $store);
        if ($view === null) {
            return null;
        }
        $rewrite = $this->urls->findOneByData([
            UrlRewrite::ENTITY_ID => $id,
            UrlRewrite::ENTITY_TYPE => 'category',
            UrlRewrite::STORE_ID => (int) $view->getId(),
            UrlRewrite::REDIRECT_TYPE => 0,
        ]);
        try {
            $base = (string) $view->getBaseUrl();
        } catch (LocalizedException) {
            return null;
        }
        $requestPath = $rewrite ? (string) $rewrite->getRequestPath() : 'catalog/category/view/id/' . $id;

        return ['path' => $requestPath, 'url' => $base . $requestPath, 'base' => $base];
    }

    /**
     * The store view's base address without the scheme, as the URL key's addon shows it ("example.com/").
     */
    public function baseLabel(string $path, int $store): ?string
    {
        $ids = array_map('intval', explode('/', $path));
        $view = isset($ids[1]) ? $this->view($ids[1], $store) : null;
        if ($view === null) {
            return null;
        }
        try {
            $base = (string) $view->getBaseUrl();
        } catch (LocalizedException) {
            return null;
        }

        return preg_replace('#\A[a-z][a-z0-9+.-]*://#i', '', $base) ?: null;
    }

    private function view(int $root, int $store): ?StoreInterface
    {
        try {
            if ($store > 0) {
                return $this->stores->getStore($store);
            }
            foreach ($this->stores->getGroups() as $group) {
                if ((int) $group->getRootCategoryId() === $root && $group->getDefaultStoreId()) {
                    return $this->stores->getStore((int) $group->getDefaultStoreId());
                }
            }
        } catch (LocalizedException) {
            return null;
        }

        return null;
    }
}
