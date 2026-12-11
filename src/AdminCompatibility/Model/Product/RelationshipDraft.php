<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Bundle\Ui\DataProvider\Product\BundleDataProvider;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Ui\DataProvider\Product\ProductDataProvider;
use Magento\Catalog\Ui\DataProvider\Product\Related\AbstractDataProvider;
use Magento\ConfigurableProduct\Ui\DataProvider\Product\Form\Modifier\ConfigurablePanel;
use Magento\Framework\Api\FilterBuilder;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Serialize\Serializer\Serialize;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\GroupedProduct\Ui\DataProvider\Product\GroupedProductDataProvider;

class RelationshipDraft
{
    private const BUNDLE_LISTING = 'bundle_product_listing';
    private const LISTINGS = [
        'related' => 'related_product_listing',
        'upsell' => 'upsell_product_listing',
        'crosssell' => 'crosssell_product_listing',
        'associated' => 'grouped_product_listing',
    ];

    public function __construct(
        private readonly UiComponentFactory $components,
        private readonly FilterBuilder $filters,
        private readonly Http $request,
        private readonly AuthorizationInterface $authorization,
        private readonly CollectionTranslator $translator,
        private readonly Serialize $serializer,
        private readonly LinkedProductDetails $details
    ) {
    }

    public function restore(Product $product, array $group, array $links): ?array
    {
        $data = $group['data'];
        foreach ($data['collections'] as &$collection) {
            $type = $this->supportedType($collection);
            if ($type === null) {
                continue;
            }
            $rows = $this->restoreRows($product, $collection, $links[$type] ?? [], $type === 'associated');
            if ($rows === null) {
                return null;
            }
            $collection['rows'] = $rows;
        }
        unset($collection);

        return $this->translator->section($data['collections'], $data['fields'], $data['markers'], $group['replaces']) + $group;
    }

    public function groupedRevision(array $group): ?string
    {
        $collections = $group['data']['collections'] ?? [];
        if (count($collections) !== 1 || $this->supportedType($collections[0]) !== 'associated') {
            return null;
        }

        $children = [];
        foreach ($collections[0]['rows'] as $row) {
            $id = $row['id'] ?? null;
            if ((!is_int($id) && !is_string($id)) || isset($children[$id]) || !is_scalar($row['position'] ?? null)) {
                return null;
            }
            $children[$id] = [(string) $row['position'], isset($row['qty']) ? (string) $row['qty'] : null];
        }
        ksort($children, SORT_STRING);
        return hash('sha256', $this->serializer->serialize($children));
    }

    public function bundleRows(Product $product, array $picker, array $ids): ?array
    {
        return ($picker['namespace'] ?? null) === self::BUNDLE_LISTING
            ? $this->listingRows($product, $picker, $ids) : null;
    }

    public function configurableItems(Product $product, array $picker, array $ids): ?array
    {
        if (($picker['namespace'] ?? null) !== ConfigurablePanel::ASSOCIATED_PRODUCT_LISTING || !$ids) {
            return null;
        }
        $codes = array_keys($picker['attributes']);
        return $this->listingItems($product, $picker['namespace'], $ids, [
            'attributes_codes' => $codes,
            'filters_modifier' => array_fill_keys($codes, ['condition_type' => 'notnull']),
        ]);
    }

    private function supportedType(array $collection): ?string
    {
        if (!preg_match('/\Alinks\[([a-z]+)\]\z/', $collection['name'], $match)
            || !isset(self::LISTINGS[$match[1]])) {
            return null;
        }

        $type = $match[1];
        if (empty($collection['linkRows']) || !empty($collection['readonly']) || empty($collection['post'])
            || ($collection['orderKey'] ?? null) !== 'position' || !empty($collection['postFields'])
            || !empty($collection['delete']) || ($collection['picker']['namespace'] ?? null) !== self::LISTINGS[$type]
        ) {
            return null;
        }
        if ($type !== 'associated') {
            return empty($collection['fields']) ? $type : null;
        }

        $field = $collection['fields'][0] ?? [];
        return count($collection['fields']) === 1 && ($field['path'] ?? null) === 'qty'
            && ($field['type'] ?? null) === 'input' && !empty($field['numeric']) && empty($field['disabled'])
            && !isset($field['showWhen']) && !isset($field['enableWhen']) ? $type : null;
    }

    private function restoreRows(Product $product, array $collection, mixed $posted, bool $withQuantity): ?array
    {
        if (!is_array($posted) || !array_is_list($posted)) {
            return null;
        }
        $rows = array_column($collection['rows'], null, 'id');
        $values = [];
        foreach ($posted as $entry) {
            if (!is_array($entry)) {
                return null;
            }
            $id = $entry['id'] ?? null;
            $position = $entry['position'] ?? null;
            $hasQuantity = $withQuantity && array_key_exists('qty', $entry);
            if (count($entry) !== ($hasQuantity ? 3 : 2) || !is_string($id) || !preg_match('/\A[1-9][0-9]{0,9}\z/', $id)
                || (string) $product->getId() === $id || isset($values[$id]) || !is_string($position)
                || !preg_match('/\A(?:0|-?[1-9][0-9]{0,9})\z/', $position)
            ) {
                return null;
            }
            if ($hasQuantity && (!is_string($entry['qty'])
                    || !preg_match('/\A(?:-?(?:[0-9]*\.)?[0-9]+(?:[eE][+-]?[0-9]+)?)?\z/', $entry['qty']))
            ) {
                return null;
            }
            $values[$id] = ['position' => $position] + ($hasQuantity ? ['qty' => $entry['qty']] : []);
        }

        $missing = array_keys(array_diff_key($values, $rows));
        if ($missing) {
            $additions = $this->listingRows($product, $collection['picker'], $missing);
            if ($additions === null) {
                return null;
            }
            $rows += $this->details->apply($additions);
        }

        $result = [];
        foreach ($values as $id => $row) {
            $result[] = $row + $rows[$id];
        }
        return $result;
    }

    private function listingRows(Product $product, array $picker, array $ids): ?array
    {
        $items = $this->listingItems($product, $picker['namespace'], $ids);
        if ($items === null) {
            return null;
        }
        $rows = [];
        foreach ($items as $id => $item) {
            $row = ['id' => (string) $id, 'name' => (string) $item['name'], 'sku' => (string) $item['sku']];
            foreach ($picker['map'] ?? [] as $field => $column) {
                if (is_string($column) && is_scalar($item[$column] ?? null)) {
                    $row[$field] ??= $item[$column];
                }
            }
            if ($picker['namespace'] === self::BUNDLE_LISTING && is_array($item['quantity_per_source'] ?? null)) {
                $row['quantity_per_source'] = $item['quantity_per_source'];
            }
            $row['thumbnail'] ??= $item['thumbnail_src'] ?? '';
            $rows[$id] = $row;
        }
        return $rows;
    }

    private function listingItems(Product $product, string $namespace, array $ids, array $listingParams = []): ?array
    {
        $params = $listingParams + [
            'current_product_id' => (int) $product->getId(),
            'current_store_id' => (int) $product->getStoreId(),
            'paging' => ['current' => 1, 'pageSize' => count($ids)],
            'filters' => [],
            'filters_modifier' => [],
        ];
        $original = array_intersect_key($this->request->getUserParams(), $params) + array_fill_keys(array_keys($params), null);
        try {
            $this->request->setParams($params);
            $listing = $this->components->create($namespace);
            $context = $listing->getContext();
            $provider = $context->getDataProvider();
            $providerType = match ($namespace) {
                self::BUNDLE_LISTING => BundleDataProvider::class,
                self::LISTINGS['associated'] => GroupedProductDataProvider::class,
                ConfigurablePanel::ASSOCIATED_PRODUCT_LISTING => ProductDataProvider::class,
                default => AbstractDataProvider::class,
            };
            if (!$provider instanceof $providerType || $provider->getPrimaryFieldName() !== 'entity_id') {
                return null;
            }
            $resource = $provider->getConfigData()['aclResource'] ?? 'Magento_Catalog::products';
            if (!is_string($resource) || !$this->authorization->isAllowed($resource)) {
                return null;
            }
            $provider->addFilter($this->filters->setField('entity_id')->setConditionType('in')->setValue($ids)->create());
            $this->prepare($listing);
            $provider->setLimit(1, count($ids));
            $data = $context->getDataSourceData($listing)[$provider->getName()]['config']['data'] ?? [];
        } finally {
            $this->request->setParams($original);
        }

        if (!is_array($data['items'] ?? null)) {
            return null;
        }
        $requested = array_fill_keys($ids, true);
        $rows = [];
        foreach ($data['items'] as $item) {
            $id = $item['entity_id'] ?? null;
            if ((!is_int($id) && !is_string($id)) || !isset($requested[$id])
                || !is_scalar($item['name'] ?? null) || !is_scalar($item['sku'] ?? null)
            ) {
                return null;
            }
            $rows[$id] = $item;
        }

        return count($rows) === count($ids) ? $rows : null;
    }

    private function prepare(UiComponentInterface $component): void
    {
        foreach ($component->getChildComponents() as $child) {
            $this->prepare($child);
        }
        $component->prepare();
    }
}
