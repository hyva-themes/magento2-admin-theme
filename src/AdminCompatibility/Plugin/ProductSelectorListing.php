<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Product\SelectorFields;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Ui\DataProvider\Product\ProductDataProvider;
use Magento\Framework\App\RequestInterface;

/**
 * Product listings that a picker opens (related, up-sell, cross-sell, grouped, bundle, linked groups) list fewer
 * columns than the product selector shows. When the selector asks, it searches name and SKU together, filters by
 * type and status, and adds visibility and quantity, whatever columns the listing itself declares.
 */
class ProductSelectorListing
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly SelectorFields $fields
    ) {
    }

    public function beforeGetData(ProductDataProvider $subject): void
    {
        $query = $this->query();
        $collection = $query === null ? null : $subject->getCollection();
        if ($collection instanceof Collection && !$collection->isLoaded()) {
            $this->fields->prepare($collection, $query);
        }
    }

    public function afterGetData(ProductDataProvider $subject, mixed $data): mixed
    {
        if ($this->query() === null || !is_array($data) || !is_array($data['items'] ?? null)) {
            return $data;
        }
        foreach ($data['items'] as &$item) {
            if (is_array($item)) {
                $item = $this->fields->describe($item);
            }
        }
        unset($item);

        return $data;
    }

    private function query(): ?array
    {
        return $this->request->getParam(SelectorFields::REQUEST_PARAM) === '1' ? $this->fields->query($this->request) : null;
    }
}
