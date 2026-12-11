<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product\Translator;

use Hyva\AdminCompatibility\Model\Product\BundleSelectionDetails;
use Hyva\AdminCompatibility\Model\Product\CollectionTranslator;
use Hyva\AdminCompatibility\Model\Product\SectionTranslatorInterface;
use Magento\Bundle\Ui\DataProvider\Product\Form\Modifier\BundlePanel;
use Magento\Catalog\Helper\Image;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\Locale\FormatInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Store\Model\Store;

class BundleItems implements SectionTranslatorInterface
{
    private const OPTIONS = 'bundle_options';
    private const SELECTIONS = 'bundle_selections';
    private const PREFIX = 'bundle_options[bundle_options]';

    public function __construct(
        private readonly CollectionTranslator $collections,
        private readonly CollectionFactory $products,
        private readonly Image $images,
        private readonly BundleSelectionDetails $details,
        private readonly FormatInterface $format,
        private readonly TimezoneInterface $timezone
    ) {
    }

    public function translate(?UiComponentInterface $section, array $source, Product $product): ?array
    {
        if ($section === null || $product->getCompositeReadonly() || (int) $product->getStoreId() !== Store::DEFAULT_STORE_ID) {
            return null;
        }
        $options = $section->getComponent(self::OPTIONS);
        $selections = $options?->getComponent('record')?->getComponent('product_bundle_container')?->getComponent(self::SELECTIONS);
        $modal = $section->getComponent('modal');
        $listing = $modal?->getComponent('bundle_product_listing');
        $ship = $section->getComponent('container_shipment_type')?->getComponent(BundlePanel::CODE_SHIPMENT_TYPE);
        $affect = $section->getComponent(BundlePanel::CODE_AFFECT_BUNDLE_PRODUCT_SELECTIONS);
        if ($options === null || $selections === null || $listing === null || $ship === null || $affect === null
            || ($this->config($options)['component'] ?? '') !== 'Magento_Bundle/js/components/bundle-dynamic-rows'
            || ($this->config($selections)['component'] ?? '') !== 'Magento_Bundle/js/components/bundle-dynamic-rows-grid'
            || ($this->config($options)['dataScope'] ?? '') !== 'data.bundle_options'
            || ($this->config($affect)['value'] ?? null) !== '1'
        ) {
            return null;
        }

        $rows = $source[self::OPTIONS][self::OPTIONS] ?? (!$product->getId() ? [] : null);
        $shipment = $this->collections->control($ship);
        if (!is_array($rows) || $shipment === null || $shipment['path'] !== 'data.product.shipment_type') {
            return null;
        }
        $shipment['name'] = 'product[shipment_type]';
        $shipment['value'] = $source['product'][BundlePanel::CODE_SHIPMENT_TYPE] ?? $shipment['default'];
        $links = $this->selectionCollection($selections, $listing, $modal, $product);
        if ($links === null) {
            return null;
        }
        $rows = $this->withThumbnails($rows, isset($links['quantityPerSource']));
        if ($rows === null) {
            return null;
        }
        $collection = $this->collections->collection($options, $rows, self::PREFIX, [self::SELECTIONS => $links]);
        if (array_diff(['title', 'type', 'required', self::SELECTIONS], array_column($collection['fields'], 'path'))) {
            return null;
        }
        $header = $section->getComponent('bundle_header')?->getComponent('add_button');
        $collection['add'] = (string) (($header ? $this->config($header)['title'] ?? null : null) ?? __('Add Option'));
        $collection['remove'] = (string) __('Remove Option');
        $collection['orderKey'] = 'position';
        $collection['orderStart'] = 0;
        $collection['postFields'] = ['option_id', 'default_title', 'position', ...array_column($collection['fields'], 'path')];

        return $this->collections->section(
            [$collection],
            [$shipment],
            [BundlePanel::CODE_AFFECT_BUNDLE_PRODUCT_SELECTIONS => 1],
            [self::PREFIX, BundlePanel::CODE_AFFECT_BUNDLE_PRODUCT_SELECTIONS, $shipment['name']]
        );
    }

    private function selectionCollection(
        UiComponentInterface $node,
        UiComponentInterface $listing,
        UiComponentInterface $modal,
        Product $product
    ): ?array {
        $collection = $this->collections->collection($node, [], self::SELECTIONS);
        // The listing's prices are formatted: the section reads them back, and writes its price range, with these.
        $priceFormat = $this->format->getPriceFormat();
        $collection['priceFormat'] = [
            'pattern' => (string) ($priceFormat['pattern'] ?? '%s'),
            'decimal' => (string) ($priceFormat['decimalSymbol'] ?? '.'),
            'group' => (string) ($priceFormat['groupSymbol'] ?? ','),
        ];
        $fields = array_column($collection['fields'], null, 'path');
        $config = $this->config($listing);
        $map = $this->config($node)['map'] ?? [];
        $required = ['is_default', 'selection_qty', 'selection_can_change_qty', 'selection_price_value', 'selection_price_type'];
        if (array_diff($required, array_keys($fields)) || ($config['ns'] ?? '') !== 'bundle_product_listing'
            || empty($config['render_url']) || ($map['product_id'] ?? '') !== 'entity_id'
            || ($map['sku'] ?? '') !== 'sku'
            || ($map['selection_qty_is_integer'] ?? '') !== 'selection_qty_is_integer'
        ) {
            return null;
        }
        if (isset($map['quantity_per_source']) || isset($fields['quantity_per_source'])) {
            $source = $node->getComponent('record')?->getComponent('source_code');
            if ($source?->getData('config/component')
                !== 'Magento_InventoryBundleProductAdminUi/js/form/element/quantity-per-source'
                || ($map['quantity_per_source'] ?? '') !== 'quantity_per_source'
                || empty($fields['quantity_per_source']['label'])
            ) {
                return null;
            }
            $collection['quantityPerSource'] = $fields['quantity_per_source']['label'];
            unset($fields['quantity_per_source']);
        }
        unset($fields['name'], $fields['sku']);
        $multi = ['path' => 'type', 'values' => ['checkbox', 'multi']];
        $fields['is_default']['singleUnless'] = $multi;
        $fields['selection_can_change_qty']['clearWhenParent'] = $multi;
        $fields['selection_qty']['positive'] = true;
        $fields['selection_qty']['integerFrom'] = 'selection_qty_is_integer';
        $fields['selection_price_value']['numeric'] = true;
        foreach (['selection_price_value', 'selection_price_type'] as $field) {
            $fields[$field]['showWhenUnchecked'] = 'product[price_type]';
        }
        $collection['fields'] = array_values($fields);
        $collection['linkRows'] = true;
        $collection['identityKey'] = 'product_id';
        $collection['orderKey'] = 'position';
        $collection['orderStart'] = 0;
        $collection['refreshOnParent'] = 'type';
        // Magento uses the submitted SKUs to validate the shared source for ship-together bundles.
        $collection['postFields'] = ['selection_id', 'option_id', 'product_id', 'sku', 'position', ...array_keys($fields)];
        $options = $this->config($modal)['options'] ?? [];
        $collection['picker'] = [
            'url' => $config['render_url'],
            'namespace' => $config['ns'],
            'label' => (string) ($options['title'] ?? __('Add Products to Option')),
            'product' => (int) $product->getId(),
            'store' => (int) $product->getStoreId(),
            'map' => array_filter($map),
            'submitLabel' => (string) ($options['buttons'][1]['text'] ?? __('Add Selected Products')),
        ];
        return $collection;
    }

    private function withThumbnails(array $rows, bool $hasSources): ?array
    {
        $ids = [];
        foreach ($rows as $row) {
            if (!is_array($row) || empty($row['option_id']) || !is_array($row[self::SELECTIONS] ?? null)) {
                return null;
            }
            foreach ($row[self::SELECTIONS] as $selection) {
                if (!is_array($selection) || empty($selection['selection_id']) || empty($selection['product_id'])
                    || !is_string($selection['sku'] ?? null) || $selection['sku'] === ''
                    || !array_key_exists('selection_qty', $selection)
                    || ($hasSources && !is_array($selection['quantity_per_source'] ?? null))
                ) {
                    return null;
                }
                $ids[] = (int) $selection['product_id'];
            }
        }
        if (!$ids) {
            return $rows;
        }
        $images = [];
        $specials = [];
        $today = $this->timezone->date()->format('Y-m-d');
        $products = $this->products->create()->setStoreId(Store::DEFAULT_STORE_ID)->addIdFilter(array_unique($ids))
            ->addAttributeToSelect(['image', 'special_price', 'special_from_date', 'special_to_date']);
        foreach ($products as $product) {
            $images[$product->getId()] = $this->images->init($product, 'product_listing_thumbnail')
                ->setImageFile($product->getImage())->getUrl();
            $specials[(int) $product->getId()] = BundleSelectionDetails::specialPriceApplies(
                $product->getData('special_price'),
                $product->getData('special_from_date'),
                $product->getData('special_to_date'),
                $today
            );
        }
        foreach ($rows as &$row) {
            foreach ($row[self::SELECTIONS] as &$selection) {
                $selection['thumbnail'] = $images[$selection['product_id']] ?? '';
            }
            unset($selection);
        }
        unset($row);
        // Link, status, stock and price for each item (read only; the selections post their own keys).
        return $this->details->apply($rows, $specials);
    }

    private function config(UiComponentInterface $component): array
    {
        return (array) $component->getData('config');
    }
}
