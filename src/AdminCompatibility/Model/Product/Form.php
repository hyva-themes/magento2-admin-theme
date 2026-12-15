<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Hyva\AdminCompatibility\Model\Form\ProviderRemainder;
use Hyva\AdminCompatibility\Model\Form\UiFormSubmission;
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
    private const FORM_NAMESPACE = 'product_form';

    /**
     * Provider data Magento's own product form components post in another shape, or not at all, and data the editor
     * posts through its own fields and markers. A module's values outside these are posted as Magento's form posts them.
     */
    private const MAGENTO_DATA = [
        'product', 'links', 'sources', 'use_default', 'downloadable', 'is_downloadable',
        'bundle_options', 'affect_bundle_product_selections', 'configurable-matrix', 'configurable-matrix-serialized',
        'attributes', 'attribute_codes', 'affect_configurable_product_attributes', 'associated_product_ids',
        'associated_product_ids_serialized', 'new-variations-attribute-set-id',
    ];

    private const MAGENTO_PRODUCT_DATA = [
        ...PreservedData::FIELDS, 'affect_product_custom_options', 'options', 'configurable_attributes_data',
        'use_default',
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
     * @param UiFormSubmission $submission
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
        private readonly ProviderRemainder $providerRemainder,
        private readonly UiFormSubmission $submission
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
        $namespace = self::FORM_NAMESPACE;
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
        // What Magento's form posts: the provider data with each field's starting value (the stock settings as their
        // "Use Config Settings" boxes set them).
        $submission = $this->submission->record($form, $source);
        $submitted = $source;
        foreach (['stock_data', 'quantity_and_stock_status'] as $key) {
            $submitted['product'][$key] = $submission['record']['product'][$key] ?? $record[$key];
        }
        $hidden = $this->preservedData->get(
            $product,
            $submitted,
            $inventory['multiSource'] ?? false,
            $optionTitles !== null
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
        $posted = $hidden + $names + $this->inheritNames($groups);
        $remainder = $this->providerValues($product, $submission, $posted, $groups);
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
     * The product form data the editor shows no field for, posted as Magento's form posts it.
     *
     * Magento's form posts its whole data source with every save: the product's attributes (each field with its
     * starting value), on a store view each field's "Use Default Value" flag, and the values a module adds. The editor
     * posts the fields it shows; the rest goes as it is, so an attribute the editor does not show keeps its value and
     * its inheritance, exactly as on Magento's page.
     *
     * @param Product $product
     * @param array $submission The form data as Magento's form posts it: UiFormSubmission::record().
     * @param array<string,mixed> $posted Names the editor posts.
     * @param array $groups The editor's sections.
     * @return array<string,string>|null
     */
    private function providerValues(Product $product, array $submission, array $posted, array $groups): ?array
    {
        $source = $submission['record'];
        $record = array_diff_key((array) ($source['product'] ?? []), array_flip(self::MAGENTO_PRODUCT_DATA));
        // Without custom options Magento's flag only tells the save there are none; with them the options editor (or
        // the store-view titles) posts it with the options.
        if (!$product->getOptions() && isset($source['product']['affect_product_custom_options'])) {
            $record['affect_product_custom_options'] = $source['product']['affect_product_custom_options'];
        }
        // Every field with Magento's "Use Default Value" box posts its flag: on a store view, and wherever a module
        // gives a field the box on the default store too (Gift Options).
        $data = ['product' => $record] + array_diff_key($source, array_flip(self::MAGENTO_DATA))
            + ['use_default' => $submission['useDefault'] + $this->imageRoleFlags($product)];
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

        return $this->providerRemainder->inputs($data, $posted, ['product', 'use_default']);
    }

    /**
     * What Magento's product form posts for the product as it is stored: its data source with each field's starting
     * value (UiFormSubmission), and its "Use Default Value" flags, the image roles' included.
     *
     * @param Product $product The product of the request, registered as Magento's product form expects.
     * @return array{record: array, useDefault: array<string,string>}|null
     */
    public function magentoSubmission(Product $product): ?array
    {
        $form = $this->component(self::FORM_NAMESPACE);
        $source = $form->getDataSourceData()['data'] ?? [];
        if (!isset($source['product'])) {
            return null;
        }
        $submission = $this->submission->record($form, $source);
        $submission['useDefault'] += $this->imageRoleFlags($product);
        return $submission;
    }

    /**
     * The image roles' "Use Default Value" flags Magento's gallery posts on a store view, as its usedDefault() works
     * them out: 1 without a store-view value, 0 with one (unless there is no default value and the role is required).
     *
     * @param Product $product
     * @return array<string,string>
     */
    private function imageRoleFlags(Product $product): array
    {
        // Magento's gallery posts the roles' boxes with its images: a product without images posts none.
        if (!$product->getStoreId() || !$product->getMediaGallery('images')) {
            return [];
        }
        $flags = [];
        foreach ($product->getMediaAttributes() as $code => $attribute) {
            if ($attribute->isScopeGlobal()) {
                continue;
            }
            $inherits = !$product->getExistsStoreValueFlag($code)
                || ($product->getAttributeDefaultValue($code) === false && $attribute->getIsRequired());
            $flags[(string) $code] = $inherits ? '1' : '0';
        }
        return $flags;
    }

    /**
     * The boxes the editor's fields post themselves: "Use Default Value" and "Use Config Settings".
     *
     * @param array $groups
     * @return array<string,true>
     */
    private function inheritNames(array $groups): array
    {
        $names = [];
        foreach ($groups as $group) {
            foreach ($group['fields'] ?? [] as $field) {
                foreach (['inherit', 'useConfig', 'configFlag'] as $box) {
                    if (isset($field[$box]['name'])) {
                        $names[(string) $field[$box]['name']] = true;
                    }
                }
            }
        }
        return $names;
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
                $category = $this->categoryCreation->prepare($this->component(CategoryCreation::FORM_NAMESPACE));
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
