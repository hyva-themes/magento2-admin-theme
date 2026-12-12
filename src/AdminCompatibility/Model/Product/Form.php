<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Hyva\AdminCompatibility\Model\Form\ProviderRemainder;
use Hyva\AdminCompatibility\Model\Product\Translator\FixedProductTax;
use Hyva\AdminCompatibility\Model\Product\Translator\MediaGallery;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Bundle\Model\Product\Type as Bundle;
use Magento\Catalog\Model\Product;
use Magento\Framework\View\Element\UiComponent\ContextFactory;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Framework\View\Layout\Data\StructureFactory;
use Magento\Framework\View\LayoutFactory;
use Magento\Store\Model\Store;
use Magento\Ui\Config\DataFactory;

class Form
{
    private const NAMESPACE = 'product_form';

    /**
     * Provider data Magento's own product form components post in another shape, or not at all, and data the editor
     * posts through its own fields and markers. A module's values outside these are posted as Magento's form posts them.
     */
    private const MAGENTO_DATA = [
        'product', 'links', 'sources', 'salable_quantity', 'use_default', 'downloadable', 'is_downloadable',
        'bundle_options', 'affect_bundle_product_selections', 'configurable-matrix', 'configurable-matrix-serialized',
        'attributes', 'attribute_codes', 'affect_configurable_product_attributes', 'associated_product_ids',
        'associated_product_ids_serialized', 'new-variations-attribute-set-id',
    ];

    private const MAGENTO_PRODUCT_DATA = [
        ...PreservedData::FIELDS, 'current_product_id', 'current_store_id', 'affect_product_custom_options', 'options',
        'configurable_attributes_data', 'url_key_create_redirect', 'use_default',
    ];

    /**
     * Wire the product_form UI component, its field translators and the store-view editors.
     *
     * @param LayoutFactory $layouts
     * @param StructureFactory $structures
     * @param ContextFactory $contexts
     * @param UiComponentFactory $components
     * @param FormFields $fields
     * @param ScopedFields $scopedFields
     * @param PreservedData $preservedData
     * @param DataFactory $uiConfig
     * @param CreationDefaults $creationDefaults
     * @param CategoryCreation $categoryCreation
     * @param ScopedDownloadable $downloads
     * @param ScopedComposite $composite
     * @param ScopedBundleTitles $bundleTitles
     * @param ScopedInventory $inventory
     * @param ScopedTierPrices $tierPrices
     * @param SaveActions $saveActions
     * @param MediaGallery $gallery
     * @param FixedProductTax $fixedTax
     * @param ScopedCustomOptions $customOptions
     * @param FallbackDiagnostics $diagnostics
     * @param StructuralEditRevision $structuralRevision
     * @param ProviderRemainder $providerRemainder
     */
    public function __construct(
        private readonly LayoutFactory $layouts,
        private readonly StructureFactory $structures,
        private readonly ContextFactory $contexts,
        private readonly UiComponentFactory $components,
        private readonly FormFields $fields,
        private readonly ScopedFields $scopedFields,
        private readonly PreservedData $preservedData,
        private readonly DataFactory $uiConfig,
        private readonly CreationDefaults $creationDefaults,
        private readonly CategoryCreation $categoryCreation,
        private readonly ScopedDownloadable $downloads,
        private readonly ScopedComposite $composite,
        private readonly ScopedBundleTitles $bundleTitles,
        private readonly ScopedInventory $inventory,
        private readonly ScopedTierPrices $tierPrices,
        private readonly SaveActions $saveActions,
        private readonly MediaGallery $gallery,
        private readonly FixedProductTax $fixedTax,
        private readonly ScopedCustomOptions $customOptions,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly StructuralEditRevision $structuralRevision,
        private readonly ProviderRemainder $providerRemainder
    ) {
    }

    /**
     * The native product editor's sections, hidden inputs and save options read from product_form.
     *
     * Returns null when the form holds a field, button or payload the editor cannot post back unchanged.
     *
     * @param Product $product
     * @return array|null
     */
    public function prepare(Product $product): ?array
    {
        $namespace = self::NAMESPACE;
        $form = $this->component($namespace);
        $source = $form->getDataSourceData()['data'] ?? [];
        $record = $source['product'] ?? [];
        $creating = !$product->getId();
        if ($creating && $record) {
            $record = $this->creationDefaults->apply($form, $record);
            $source['product'] = $record;
        }
        if (!$record || !isset($record['stock_data']) || !isset($record['quantity_and_stock_status'])) {
            return null;
        }
        $declarations = $this->uiConfig->create(['componentName' => $namespace])->get($namespace);
        $buttons = $declarations['arguments']['data']['buttons'] ?? [];
        $saveOptions = $this->saveActions->prepare($buttons);
        if ($saveOptions === null) {
            $this->diagnostics->record('form-toolbar-button-unsupported', [
                'component' => $namespace,
                'button' => 'save',
                'class' => $buttons['save'] ?? '',
            ]);
            return null;
        }
        $scoped = (int) $product->getStoreId() !== Store::DEFAULT_STORE_ID;
        $groups = $scoped
            ? $this->scopedFields->groups($form, $record, $product, $source)
            : $this->fields->groups($form, $source, $product, $declarations['children'] ?? []);
        if (!$groups) {
            return null;
        }
        $categoryCreation = $this->categoryPopup($form, $groups);
        if ($categoryCreation === null) {
            return null;
        }
        $attributeSets = $scoped ? [] : $this->creationDefaults->getAttributeSets($form);
        if (!in_array(
            (int) $product->getAttributeSetId(),
            array_map('intval', array_column($attributeSets, 'value')),
            true
        )) {
            if ($creating) {
                return null;
            }
            $attributeSets = [];
        }
        $inventory = $scoped ? $this->inventory->prepare($product, $form, $source) : null;
        if ($scoped && $inventory === null) {
            return null;
        }
        $optionTitles = $scoped && $product->getOptions()
            ? $this->customOptions->prepare($form, $record, $product) : null;
        $rendered = [];
        foreach ($groups as $group) {
            foreach ($group['fields'] ?? [] as $field) {
                if (preg_match(
                    '/\Ause_default\[([a-z0-9_]+)\]\z/',
                    (string) ($field['inherit']['name'] ?? ''),
                    $match
                )) {
                    $rendered[] = $match[1];
                }
                // A store-view field without "Use Default Value", such as a gift card information pair, posts its
                // own value and flag.
                foreach (isset($field['inherit']) || $field['disabled'] ? [] : [
                    $field['name'], $field['useConfig']['name'] ?? '', $field['configFlag']['name'] ?? '',
                ] as $name) {
                    if (preg_match('/\Aproduct\[([a-z0-9_]+)\]\z/', (string) $name, $match)) {
                        $rendered[] = $match[1];
                    }
                }
            }
        }
        // Store-view fields the form renders submit their own inheritance, so they are not preserved.
        $hidden = $this->preservedData->get(
            $product,
            $source,
            $inventory['multiSource'] ?? false,
            $optionTitles !== null,
            $rendered
        );
        if ($hidden === null) {
            $this->diagnostics->record('form-payload-unsupported', ['component' => $namespace]);
            return null;
        }
        $fixedTaxAttributes = $this->fixedTax->attributes($product);
        $structuralRevision = $creating ? null : $this->structuralRevision->fingerprint(
            $product,
            $source,
            $hidden,
            array_keys($fixedTaxAttributes)
        );
        if ($optionTitles !== null) {
            $hidden[ScopedCustomOptions::TOKEN] = $optionTitles['marker'];
            $groups[] = $optionTitles;
            usort(
                $groups,
                static fn (array $first, array $second): int => $first['sortOrder'] <=> $second['sortOrder']
            );
        }
        if ($inventory !== null) {
            $hidden[ScopedInventory::MARKER] = $inventory['marker'];
        }
        if ($scoped) {
            $pricing = $this->tierPrices->prepare($product, $form, $source);
            if ($pricing === null) {
                return null;
            }
            if ($pricing['marker'] !== null) {
                $hidden[ScopedTierPrices::TOKEN] = $pricing['marker'];
            }
            if ($pricing['editProof'] !== null) {
                $hidden[ScopedTierPriceEdit::PROOF] = $pricing['editProof'];
            }
            if ($pricing['group']) {
                $groups[] = $pricing['group'];
                usort(
                    $groups,
                    static fn (array $first, array $second): int => $first['sortOrder'] <=> $second['sortOrder']
                );
            }
        }
        if ($scoped && ($gallery = $this->gallery->translate($form->getComponent('gallery'), $source, $product))) {
            if ($gallery['marker'] !== null) {
                $hidden[ScopedGallery::MARKER] = $gallery['marker'];
            }
            $groups[] = $gallery + ['id' => 'gallery', 'fields' => []];
            usort(
                $groups,
                static fn (array $first, array $second): int => $first['sortOrder'] <=> $second['sortOrder']
            );
        }
        if ($this->downloads->appliesTo($product)) {
            $token = $this->downloads->prepare($product, $source);
            if ($token === null) {
                return null;
            }
            $hidden[ScopedDownloadable::TOKEN] = $token;
            $titles = $this->downloads->prepareFields($product, $form, $source);
            if ($titles !== null) {
                $hidden[ScopedDownloadable::TITLE_TOKEN] = $titles['marker'];
                $groups[] = $titles;
                usort(
                    $groups,
                    static fn (array $first, array $second): int => $first['sortOrder'] <=> $second['sortOrder']
                );
            }
        }
        if ($scoped && in_array($product->getTypeId(), ScopedComposite::TYPES, true)) {
            $markers = $this->composite->prepare($product, $form, $source);
            if ($markers === null) {
                return null;
            }
            $this->removePreserved($hidden, 'links');
            $hidden += $markers;
            if ($product->getTypeId() === Bundle::TYPE_CODE) {
                $titles = $this->bundleTitles->prepare($form, $source, $product);
                if ($titles === null) {
                    return null;
                }
                if ($titles) {
                    $hidden[ScopedBundleTitles::PROOF] = $titles['proof'];
                    unset($titles['proof']);
                    $groups[] = $titles;
                    usort(
                        $groups,
                        static fn (array $first, array $second): int => $first['sortOrder'] <=> $second['sortOrder']
                    );
                }
            }
        }
        $hasFixedTax = $fixedTaxAttributes !== [];
        $controlCount = 0;
        $names = [];
        foreach ($groups as $group) {
            $controlCount += $group['inputCount'] ?? 0;
            foreach ($group['replaces'] ?? [] as $prefix) {
                $this->removePreserved($hidden, $prefix);
            }
            foreach ($group['fields'] as $field) {
                $name = $field['name'];
                if ($field['type'] === FixedProductTax::TYPE) {
                    if (!$scoped && $field['disabled']) {
                        return null;
                    }
                    unset($fixedTaxAttributes[$field['scope']]);
                }
                if (isset($field['inherit'])) {
                    unset($hidden[$name], $hidden[$field['inherit']['name']]);
                }
                if ($field['disabled'] && empty($field['redirectWhenChanged'])) {
                    continue;
                }
                if (!empty($field['replacesPreserved'])) {
                    $this->removePreserved($hidden, $field['replacesPreserved']);
                }
                if (isset($names[$name]) || isset($hidden[$name])) {
                    $this->diagnostics->record('form-field-unsupported', [
                        'component' => $namespace, 'field' => (string) ($field['scope'] ?? ''),
                        'detail' => 'duplicate-name',
                    ]);
                    return null;
                }
                $names[$name] = true;
                $controlCount += isset($field['inherit']) ? 1 : 0;
                $controlCount += isset($field['configFlag']) ? 2 : 0;
                $controlCount += (int) ($field['inputCount'] ?? 0);
                $controlCount += match ($field['type']) {
                    'multiselect' => count(
                        is_array($field['value']) ? $field['value'] : explode(',', (string) $field['value'])
                    ) + 1,
                    'checkbox' => 2,
                    FixedProductTax::TYPE => count($field['value']) * 4,
                    default => 1,
                };
            }
        }
        if ($fixedTaxAttributes) {
            return null;
        }
        if ($scoped && $hasFixedTax) {
            $hidden[FixedProductTax::MARKER] = $this->fixedTax->token($product);
        }
        $remainder = $this->providerValues($product, $source, $hidden + $names, $groups);
        if ($remainder === null) {
            $this->diagnostics->record('form-provider-data-unsupported', ['component' => $namespace]);
            return null;
        }
        $hidden += $remainder;
        $inputLimit = (int) ini_get('max_input_vars');
        if ($inputLimit > 0 && $controlCount + count($hidden) + 7 > $inputLimit) {
            $this->diagnostics->record('form-input-limit-exceeded', ['component' => $namespace]);
            return null;
        }

        return [
            'structuralRevision' => $structuralRevision,
            'groups' => $groups,
            'hidden' => $hidden,
            'inputLimit' => $inputLimit,
            'scoped' => $scoped,
            'attributeSets' => $attributeSets,
            'attributeAssignment' => $this->attributeAssignment($form),
            'categoryCreation' => $categoryCreation,
            'saveOptions' => $saveOptions,
        ];
    }

    /**
     * The values a module adds to the product's form data without a field the editor shows.
     *
     * Magento's form posts its whole data source, so these come back with every save there. The product's attributes
     * are left out: the editor posts the ones it shows and leaves the rest as stored, and on a store view an
     * attribute it does not show keeps inheriting (see PreservedData), as it does on Magento's page.
     *
     * @param Product $product
     * @param array $source The product's form data.
     * @param array<string,mixed> $posted Names the editor posts.
     * @param array $groups The editor's sections.
     * @return array<string,string>|null
     */
    private function providerValues(Product $product, array $source, array $posted, array $groups): ?array
    {
        $record = array_diff_key(
            (array) ($source['product'] ?? []),
            $product->getAttributes(),
            array_flip(self::MAGENTO_PRODUCT_DATA)
        );
        foreach (array_keys($record) as $key) {
            // Magento's "Use Config Settings" flags travel with the attribute they belong to.
            if (str_starts_with((string) $key, 'use_config_')) {
                unset($record[$key]);
            }
        }
        foreach ($groups as $group) {
            foreach ($group['replaces'] ?? [] as $prefix) {
                $posted[$prefix] = true;
            }
            // A section's markers (Linked Products' product[hyva_linked_products_present]) post the value already.
            foreach (array_keys((array) ($group['data']['markers'] ?? [])) as $marker) {
                $posted[$marker] = true;
            }
            foreach ($group['fields'] ?? [] as $field) {
                if (!empty($field['replacesPreserved'])) {
                    $posted[$field['replacesPreserved']] = true;
                }
            }
        }

        return $this->providerRemainder->inputs(
            ['product' => $record] + array_diff_key($source, array_flip(self::MAGENTO_DATA)),
            $posted,
            ['product']
        );
    }

    /**
     * The New Category popup for the Categories field, and the field marked to open it.
     *
     * @param UiComponentInterface $form
     * @param array $groups
     * @return array|null Empty when there is no editable Categories field or no access; null when it cannot be shown.
     */
    private function categoryPopup(UiComponentInterface $form, array &$groups): ?array
    {
        foreach ($groups as &$group) {
            foreach ($group['fields'] as &$field) {
                if ($field['name'] !== 'product[category_ids]' || $field['disabled']) {
                    continue;
                }
                $allowed = $this->categoryCreation->canOpen($form);
                if ($allowed !== true) {
                    return $allowed === false ? [] : null;
                }
                $category = $this->categoryCreation->prepare($this->component(CategoryCreation::NAMESPACE));
                if ($category) {
                    $field['categoryCreation'] = true;
                    $category['target'] = $field['id'];
                }
                return $category;
            }
        }
        return [];
    }

    /**
     * The Add Attribute popup's URLs and target group, with the create-attribute form when it is the stock one.
     *
     * @param UiComponentInterface $form
     * @return array|null
     */
    private function attributeAssignment(UiComponentInterface $form): ?array
    {
        $modal = $form->getChildComponents()['add_attribute_modal'] ?? null;
        $listing = $modal?->getChildComponents()['product_attributes_grid'] ?? null;
        $config = $listing?->getConfiguration() ?? [];
        if (($config['component'] ?? null) !== 'Magento_Catalog/js/components/attributes-insert-listing'
            || ($config['ns'] ?? null) !== 'product_attributes_grid'
            || empty($config['addAttributeUrl']) || empty($config['render_url'])
            || empty($config['groupCode']) || empty($config['groupName']) || !isset($config['groupSortOrder'])
        ) {
            return null;
        }

        $assignment = array_intersect_key($config, array_flip([
            'addAttributeUrl', 'render_url', 'groupCode', 'groupName', 'groupSortOrder',
        ]));
        $createModal = $modal->getChildComponents()['create_new_attribute_modal'] ?? null;
        $createForm = $createModal?->getChildComponents()['product_attribute_add_form'] ?? null;
        $create = $createForm?->getConfiguration() ?? [];
        if (($create['component'] ?? null) === 'Magento_Catalog/js/components/new-attribute-insert-form'
            && !empty($create['saveUrl']) && !empty($create['validateUrl'])
        ) {
            $assignment['create'] = ['save' => $create['saveUrl'], 'validate' => $create['validateUrl']];
        }
        return $assignment;
    }

    /**
     * Remove a preserved input and every input nested under its name.
     *
     * @param array<string,mixed> $hidden
     * @param string $prefix
     * @return void
     */
    private function removePreserved(array &$hidden, string $prefix): void
    {
        foreach (array_keys($hidden) as $name) {
            if ($name === $prefix || str_starts_with($name, $prefix . '[')) {
                unset($hidden[$name]);
            }
        }
    }

    /**
     * Prepare a UI component and all of its children, children first.
     *
     * @param UiComponentInterface $component
     * @return void
     */
    private function prepareComponent(UiComponentInterface $component): void
    {
        foreach ($component->getChildComponents() as $child) {
            $this->prepareComponent($child);
        }
        $component->prepare();
    }

    /**
     * Create and prepare a UI component on its own layout.
     *
     * @param string $namespace
     * @return UiComponentInterface
     */
    private function component(string $namespace): UiComponentInterface
    {
        $form = $this->components->create($namespace, null, [
            'context' => $this->contexts->create(
                ['namespace' => $namespace, 'pageLayout' => $this->layouts->create()]
            ),
            'structure' => $this->structures->create(),
        ]);
        $this->prepareComponent($form);
        return $form;
    }
}
