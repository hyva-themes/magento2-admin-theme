<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Hyva\AdminCompatibility\Model\Form\FieldExtensions;
use Hyva\AdminCompatibility\Model\Form\SelectInitialValue;
use Hyva\AdminCompatibility\Model\Form\UiDateFormat;
use Hyva\AdminCompatibility\Model\Product\Translator\FixedProductTax;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Bundle\Model\Product\Type as BundleType;
use Magento\Catalog\Model\Product;
use Magento\Cms\Model\Wysiwyg\Config as WysiwygConfig;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\Manager;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\DataSource;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;
use Magento\Ui\Component\HtmlContent;

class FormFields
{
    private const AUXILIARY_COMPONENTS = [
        'assign_sources_configurable_modal',
        'import_options_modal', 'configurable_associated_product_modal',
        'configurable_attribute_set_handler_modal', 'select_store_modal',
        'create_category_modal', 'add_attribute_modal',
    ];

    private const LEGACY_FIELDS = [
        'product-details/container_price/advanced_pricing_button',
        'advanced_pricing_modal/advanced-pricing/tier_price',
        'product-details/container_category_ids/create_category_button',
        'product-details/attribute_set_id',
        'product-details/quantity_and_stock_status_qty/advanced_inventory_button',
    ];

    private const STOCK_FIELDS = [
        'product-details/container_quantity_and_stock_status/quantity_and_stock_status' => 'is_in_stock',
        'product-details/quantity_and_stock_status_qty/qty' => 'qty',
    ];

    private const RESERVED_ROOT_NAMES = [
        'id', 'store', 'set', 'type', 'key', 'form_key', 'back', 'product', 'links', 'use_default',
        'downloadable', 'is_downloadable', 'bundle_options', 'bundle_selections', 'copy_to_stores',
        'options_use_default',
    ];

    private const STANDARD_COMPONENTS = [
        'input' => ['', 'Magento_Ui/js/form/element/abstract'],
        'textarea' => ['', 'Magento_Ui/js/form/element/textarea'],
        'select' => ['', 'Magento_Ui/js/form/element/select'],
        'multiselect' => ['', 'Magento_Ui/js/form/element/multiselect'],
        'checkbox' => ['Magento_Ui/js/form/element/single-checkbox'],
        'hidden' => ['', 'Magento_Ui/js/form/element/abstract'],
        'date' => ['Magento_Ui/js/form/element/date'],
        'wysiwyg' => ['Magento_Ui/js/form/element/wysiwyg', 'Magento_PageBuilder/js/form/element/wysiwyg'],
    ];

    private const EXISTING_PRODUCT_FIELDS = [
        'sku' => 'Magento_Catalog/js/components/import-handler',
        'price' => 'Magento_ConfigurableProduct/js/components/price-configurable',
        'meta_title' => 'Magento_Catalog/js/components/import-handler',
        'meta_keyword' => 'Magento_Catalog/js/components/import-handler',
        'meta_description' => 'Magento_Catalog/js/components/import-handler',
    ];

    private const BUNDLE_BINDINGS = [
        'price' => 'price_type',
        'tax_class_id' => 'price_type',
        'weight' => 'weight_type',
        'msrp' => 'price_type',
        'msrp_display_actual_price_type' => 'price_type',
    ];

    /**
     * Legacy field paths the editor skips, keyed by path; built on first use.
     *
     * @var array<string, int>|null
     */
    private ?array $legacyPaths = null;

    /**
     * @param ScopeConfigInterface $config
     * @param Manager $modules
     * @param WysiwygConfig $wysiwyg
     * @param FixedProductTax $fixedTax
     * @param FallbackDiagnostics $diagnostics
     * @param FieldExtensions $extensions
     * @param array $sectionTranslators
     * @param array $legacyFields
     * @param array $useConfigFlags
     * @param array $rowFields
     * @param array $componentAliases
     */
    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly Manager $modules,
        private readonly WysiwygConfig $wysiwyg,
        private readonly FixedProductTax $fixedTax,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly FieldExtensions $extensions,
        private readonly array $sectionTranslators = [],
        private readonly array $legacyFields = [],
        private readonly array $useConfigFlags = [],
        private readonly array $rowFields = [],
        private readonly array $componentAliases = []
    ) {
    }

    /**
     * Translate the product form's sections into editor groups, or null when any section is unsupported.
     *
     * @param UiComponentInterface $form
     * @param array $source
     * @param Product $product
     * @param array $declarations
     * @return array|null
     */
    public function groups(
        UiComponentInterface $form,
        array $source,
        Product $product,
        array $declarations = []
    ): ?array {
        $source['product']['product_has_weight'] ??= (int) $product->getTypeInstance()->hasWeight();
        $bundle = $product->getTypeId() === BundleType::TYPE_CODE;
        $groups = [];
        $sections = $this->ordered($form);
        foreach (array_diff_key($declarations, $sections) as $name => $declaration) {
            $wrapper = $declaration['arguments']['data']['wrapper'] ?? [];
            if (($declaration['attributes']['class'] ?? '') === HtmlContent::class
                && ($wrapper['componentType'] ?? '') === 'fieldset' && !empty($wrapper['label'])
            ) {
                $sections[$name] = null;
            }
        }

        foreach ($sections as $name => $group) {
            if ($group instanceof DataSource) {
                continue;
            }
            $declared = $declarations[$name]['arguments']['data'] ?? [];
            $wrapper = $declared['wrapper'] ?? [];
            $config = (array) ($group?->getData('config') ?? $declared['config'] ?? []);
            if (!($config['visible'] ?? true) || !($wrapper['visible'] ?? true) || !($wrapper['canShow'] ?? true)
                || ($group === null && !empty($declared['disabled']))
            ) {
                continue;
            }
            $label = (string) ($config['label'] ?? $wrapper['label'] ?? '');
            $section = [
                'id' => $name,
                'label' => $label === '' && $name === 'product-details' ? (string) __('Product Details') : $label,
                'sortOrder' => (int) ($config['sortOrder'] ?? 0),
                'fields' => [],
            ];
            $translator = $this->sectionTranslators[$name] ?? null;
            $translated = $translator instanceof SectionTranslatorInterface
                ? $translator->translate($group, $source, $product)
                : null;
            if ($translated !== null) {
                if ($translator instanceof Configurations && $group && !empty($translated['data']['rowActions'])) {
                    $translated['data']['manualPicker'] = $translator->manualPicker(
                        $group,
                        $sections['configurable_associated_product_modal'] ?? null,
                        $source,
                        $product
                    );
                    if (!empty($translated['data']['sourceEditors'])) {
                        $translated['data']['sourcePicker'] = $translator->sourcePicker(
                            $group,
                            $sections['assign_sources_configurable_modal'] ?? null
                        );
                        if ($translated['data']['sourcePicker'] === null) {
                            $translated['data']['sourceEditors'] = array_filter(
                                $translated['data']['sourceEditors'],
                                static fn (array $editor): bool => (bool) $editor['rows']
                            );
                            $translated['inputCount'] -= (int) !$translated['data']['sourceEditors'];
                        }
                    }
                    $translated['inputCount'] += (int) (bool) $translated['data']['manualPicker'];
                }
                if ($translator instanceof Configurations && $group && !empty($translated['data']['new'])
                    && !empty($translated['data']['generationSet']) && !empty($translated['data']['sourceMatrix'])
                ) {
                    $translated['data']['generationSourcePicker'] = $translator->sourcePicker(
                        $group,
                        $sections['assign_sources_configurable_modal'] ?? null
                    );
                    $translated['inputCount'] += (int) (bool) $translated['data']['generationSourcePicker'];
                }
                if ($name === 'advanced_pricing_modal') {
                    $pricing = $group?->getComponent('advanced-pricing');
                    if (!$pricing instanceof Fieldset
                        || ($pricing->getData('config')['dataScope'] ?? '') !== 'data.product'
                    ) {
                        return null;
                    }
                    $fields = $this->fields(
                        $pricing,
                        $name . '/advanced-pricing',
                        $source['product'],
                        false,
                        $product,
                        '',
                        $bundle
                    );
                    if ($fields === null) {
                        return null;
                    }
                    $translated['fields'] = $this->withCreationDefaults($fields, $product);
                    $details = $sections['product-details'] ?? null;
                    $section['sortOrder'] = (int) ($details?->getData('config')['sortOrder'] ?? 10) + 1;
                }
                if ($name === 'advanced_inventory_modal') {
                    $details = $sections['product-details'] ?? null;
                    $section['sortOrder'] = (int) ($details?->getData('config')['sortOrder'] ?? 10) + 2;
                }
                foreach ((array) ($translated['fieldsets'] ?? []) as $nested) {
                    // Plain fieldsets inside a translated section still come from Magento's merged configuration.
                    $child = $group?->getChildComponents()[$nested] ?? null;
                    $extra = $child instanceof Fieldset
                        && ($child->getData('config')['dataScope'] ?? '') === 'data.product'
                        ? $this->fields($child, $name . '/' . $nested, $source['product'], false, $product, '', $bundle)
                        : null;
                    if ($extra === null) {
                        $this->diagnostics->record('form-group-unsupported', [
                            'component' => 'product_form', 'group' => $name, 'field' => (string) $nested,
                        ]);
                        return null;
                    }
                    if ($extra) {
                        $translated['fields'] = [
                            ...($translated['fields'] ?? []),
                            ...$this->withCreationDefaults($extra, $product)
                        ];
                        $translated['fieldsFirst'] = true;
                    }
                }
                unset($translated['fieldsets']);
                if (!empty($translated['fields']) || !empty($translated['template'])) {
                    $groups[] = $translated + $section;
                }
                continue;
            }
            if (in_array($name, self::AUXILIARY_COMPONENTS, true)) {
                continue;
            }
            if ($group === null) {
                $this->diagnostics->record('form-group-unsupported', [
                    'component' => 'product_form', 'group' => $name, 'class' => HtmlContent::class,
                ]);
                return null;
            }
            if ($name === 'salable_quantity') {
                $stocks = $this->salableQuantities($source['salable_quantity'] ?? null);
                if ($stocks !== null && $label !== '') {
                    $groups[] = ['salableQuantities' => $stocks] + $section;
                }
                continue;
            }
            $scope = (string) ($config['dataScope'] ?? '');
            $root = $scope === 'data';
            if (!($group instanceof Fieldset)
                || (!$root && $scope !== 'data.product' && !str_starts_with($scope, 'data.product.'))
            ) {
                $this->diagnostics->record('form-group-unsupported', [
                    'component' => 'product_form', 'group' => $name, 'class' => $group::class,
                    'control' => $config['component'] ?? '',
                ]);
                return null;
            }
            $prefix = str_starts_with($scope, 'data.product.') ? substr($scope, strlen('data.product.')) : '';
            $fields = $root
                ? $this->translateRootFields($group, $source, $product)
                : $this->fields($group, $name, $source['product'], false, $product, $prefix, $bundle);
            if ($fields === null) {
                return null;
            }
            if ($fields) {
                $groups[] = ['fields' => $this->withCreationDefaults($fields, $product)] + $section;
            }
        }

        usort(
            $groups,
            static fn (array $first, array $second): int => $first['sortOrder'] <=> $second['sortOrder']
        );

        return $groups && $this->dependenciesResolve($groups) ? $groups : null;
    }

    /**
     * Check that every field depending on another field has that field among the ones the editor shows.
     *
     * Fields that follow another field of the form, such as gift card open amounts following "Open Amount", need that
     * field among the ones the editor shows.
     *
     * @param array $groups
     * @return bool
     */
    private function dependenciesResolve(array $groups): bool
    {
        $controls = [];
        foreach ($groups as $group) {
            foreach ($group['fields'] ?? [] as $field) {
                $controls[$field['id'] ?? ''] = $field['type'] ?? '';
            }
        }
        foreach ($groups as $group) {
            foreach ($group['fields'] ?? [] as $field) {
                $trigger = $field['enabledBy'] ?? null;
                $minimum = $field['minimumFrom'] ?? null;
                if (($trigger !== null && ($controls[$trigger] ?? null) !== 'checkbox')
                    || ($minimum !== null && ($controls[$minimum] ?? null) !== 'input')
                ) {
                    $this->diagnostics->record('form-field-unsupported', [
                        'component' => 'product_form', 'field' => (string) $field['scope'],
                        'control' => 'depends on ' . ($trigger ?? $minimum),
                    ]);
                    return false;
                }
            }
        }
        return true;
    }

    /**
     * A list Magento edits with dynamic rows and a module declares under `rowFields`, keyed by attribute code.
     *
     * @param UiComponentInterface $node
     * @param array $record
     * @param Product $product
     * @param bool $scoped
     * @return array|false|null the field, false when no declared translator owns the component,
     *     null when it is unsupported
     */
    public function rowField(
        UiComponentInterface $node,
        array $record,
        Product $product,
        bool $scoped
    ): array|false|null {
        $translator = $this->rowFields[(string) $node->getName()] ?? null;
        if (!$translator instanceof RowFieldInterface
            || ($node->getData('config/componentType') ?? '') !== 'dynamicRows'
        ) {
            return false;
        }
        $field = $translator->translate($node, $record, $product, $scoped);
        if ($field === null) {
            $this->diagnostics->record('form-field-unsupported', [
                'component' => 'product_form', 'field' => (string) $node->getName(),
                'control' => (string) ($node->getData('config/component') ?? ''),
            ]);
        }
        return $field;
    }

    /**
     * Put a rejected save's posted dynamic rows back into their row field, through the translator that owns it.
     *
     * @param array $posted
     * @param array $field
     * @return bool
     */
    public function restoreRows(array &$posted, array &$field): bool
    {
        $translator = $this->rowFields[(string) ($field['rowField'] ?? '')] ?? null;
        return $translator instanceof RowFieldInterface && $translator->restoreRows($posted, $field);
    }

    /**
     * Translate the Fixed Product Tax dynamic rows into an editor field, or null when unsupported.
     *
     * @param UiComponentInterface $node
     * @param array $record
     * @param Product $product
     * @param bool $scoped
     * @return array|null
     */
    public function fixedTaxField(
        UiComponentInterface $node,
        array $record,
        Product $product,
        bool $scoped = false
    ): ?array {
        return $this->fixedTax->translate($node, $record, $product, $scoped);
    }

    /**
     * Translate the product alerts section through its declared translator, or null when none applies.
     *
     * @param UiComponentInterface $section
     * @param Product $product
     * @return array|null
     */
    public function alerts(UiComponentInterface $section, Product $product): ?array
    {
        $translator = $this->sectionTranslators['alerts'] ?? null;
        return $translator instanceof SectionTranslatorInterface
            ? $translator->translate($section, [], $product)
            : null;
    }

    /**
     * Mark fields of a new product that must be sent even when untouched (checkboxes, prefilled, required, masked).
     *
     * @param array $fields
     * @param Product $product
     * @return array
     */
    private function withCreationDefaults(array $fields, Product $product): array
    {
        if (!$product->getId()) {
            foreach ($fields as &$field) {
                if ($field['type'] === 'checkbox' || $field['value'] !== '' || $field['required']
                    || !empty($field['mask'])
                ) {
                    $field['omitUntouched'] = false;
                }
            }
            unset($field);
        }
        return $fields;
    }

    /**
     * Turn the salable quantity data into per-stock rows with their sources, or null when the data is malformed.
     *
     * @param mixed $data
     * @return array<int, array{label: string, quantity: mixed, sources: array}>|null
     */
    private function salableQuantities(mixed $data): ?array
    {
        if (!is_array($data) || !$data) {
            return null;
        }
        $rows = [];
        foreach ($data as $row) {
            if (!is_array($row) || !isset($row['stock_name']) || !is_string($row['stock_name'])
                || !array_key_exists('qty', $row)
                || (!is_numeric($row['qty']) && !($row['qty'] === null && ($row['manage_stock'] ?? null) === false))
            ) {
                return null;
            }
            $sources = [];
            foreach ((array) ($row['sources'] ?? []) as $source) {
                if (!is_array($source) || !is_string($source['source_name'] ?? null)
                    || !is_numeric($source['physical'] ?? null) || !is_numeric($source['reserved'] ?? null)
                    || !is_numeric($source['salable'] ?? null)
                ) {
                    return null;
                }
                $sources[] = $source;
            }
            $rows[] = ['label' => $row['stock_name'], 'quantity' => $row['qty'], 'sources' => $sources];
        }

        return $rows;
    }

    /**
     * Translate a fieldset's child fields into editor fields, or null when any child is unsupported.
     *
     * @param UiComponentInterface $group
     * @param string $path
     * @param array $record
     * @param bool $root
     * @param Product $product
     * @param string $prefix
     * @param bool $bundle
     * @return array|null
     */
    private function fields(
        UiComponentInterface $group,
        string $path,
        array $record,
        bool $root,
        Product $product,
        string $prefix = '',
        bool $bundle = false
    ): ?array {
        $fields = [];
        foreach ($this->ordered($group) as $child) {
            $childPath = $path . '/' . $child->getName();
            $this->legacyPaths ??= array_flip(
                array_filter([...self::LEGACY_FIELDS, ...$this->legacyFields], 'is_string')
            );
            if (isset($this->legacyPaths[$childPath])) {
                continue;
            }
            $config = $this->extensions->configuration($child);
            if ($childPath === 'product-details/container_quantity_and_stock_status'
                && ($config['formElement'] ?? '') === 'container' && !$child->getChildComponents()
            ) {
                continue;
            }
            if (isset($config['visible']) && !$config['visible'] && ($config['formElement'] ?? '') !== 'hidden') {
                continue;
            }
            $rows = $root || $prefix !== '' ? false : $this->rowField($child, $record, $product, false);
            if ($rows !== false) {
                if ($rows === null) {
                    return null;
                }
                $fields[] = $rows;
                continue;
            }
            if (($config['dataType'] ?? null) === FixedProductTax::TYPE) {
                $field = $root || $prefix !== '' ? null : $this->fixedTaxField($child, $record, $product);
                if ($field === null) {
                    return null;
                }
                $fields[] = $field;
                continue;
            }
            if ($path === 'websites' && preg_match('/\Acopy_to_stores\.(\d+)\z/', (string) $child->getName(), $match)) {
                $copies = $this->websiteCopyFields($child, $record, $match[1]);
                if ($copies === null) {
                    return null;
                }
                $fields = [...$fields, ...$copies];
                continue;
            }
            $pair = $root ? null : $this->useConfigPair($child, $config);
            if ($pair !== null) {
                $field = $this->useConfigField($pair[0], $pair[1], $record, $prefix);
                if ($field === null) {
                    return null;
                }
                $fields[] = $field;
                continue;
            }
            $checked = $root ? null : $this->checkedPair($child, $config);
            if ($checked !== null) {
                $field = $this->checkedPairField($checked, $record, $prefix);
                if ($field === null) {
                    return null;
                }
                $fields[] = $field;
                continue;
            }
            if ($child->getChildComponents()) {
                if (!in_array(
                    $config['component'] ?? '',
                    ['', 'uiComponent', 'Magento_Ui/js/form/components/group'],
                    true
                )
                    || array_filter(
                        array_intersect_key($config, array_flip(['imports', 'exports', 'links', 'listens']))
                    )
                ) {
                    $this->diagnostics->record('form-group-unsupported', [
                        'component' => 'product_form', 'group' => $path, 'field' => $child->getName(),
                        'control' => $config['component'] ?? '',
                    ]);
                    return null;
                }
                $scope = $this->nestedScope($prefix, (string) ($config['dataScope'] ?? ''));
                $nested = $this->fields($child, $childPath, $record, $root, $product, $scope, $bundle);
                if ($nested === null) {
                    return null;
                }
                $fields = [...$fields, ...$nested];
                continue;
            }
            $stock = self::STOCK_FIELDS[$childPath] ?? null;
            if ($stock !== null) {
                if (!empty($config['disabled'])) {
                    continue;
                }
                $config = $this->stockControl($stock, $config, !empty($record['stock_data']['is_qty_decimal']));
                if ($config === null) {
                    return null;
                }
                $config['dataScope'] = 'quantity_and_stock_status.' . $stock;
            }
            if ($childPath === 'search-engine-optimization/container_url_key/url_key_create_redirect') {
                $field = $this->urlRedirect($child);
                if ($field === null) {
                    return null;
                }
                $fields[] = $field;
                continue;
            }

            $category = $childPath === 'product-details/container_category_ids/category_ids';
            if ($category) {
                if (($config['component'] ?? '') !== 'Magento_Catalog/js/components/new-category') {
                    return null;
                }
                $config['component'] = 'Magento_Ui/js/form/element/multiselect';
                $config['formElement'] = 'multiselect';
                $config['options'] = $this->treeOptions($config['options'] ?? []);
                unset($config['listens']);
            }
            $website = $path === 'websites' && str_starts_with((string) ($config['dataScope'] ?? ''), 'website_ids.');
            if ($website) {
                $config['label'] = $config['description'] ?? $config['label'] ?? '';
            }
            $weightSwitch = ($config['dataScope'] ?? '') === 'product_has_weight'
                && $path === 'product-details/container_weight';
            if ($weightSwitch) {
                $config['label'] = __('Physical Product');
                $config['value'] = $record['product_has_weight'] ?? '1';
            }
            $fieldScope = (string) ($config['dataScope'] ?? '');
            $binding = $bundle && (str_starts_with($path, 'product-details/')
                || str_starts_with($path, 'advanced_pricing_modal/advanced-pricing/'))
                ? (self::BUNDLE_BINDINGS[$fieldScope] ?? null)
                : null;
            if ($binding !== null && !$this->removeBundleImport($config, $binding)) {
                return null;
            }
            if ($bundle && $prefix === '' && in_array($fieldScope, ['price_type', 'weight_type', 'sku_type'], true)) {
                $config['required'] = false;
            }
            $config = $root ? $config : $this->alias($child, $config);
            if ($config === null) {
                return null;
            }
            $enabledBy = $root || $prefix !== '' ? null : $this->checkedImport($config);
            $minimumFrom = $root || $prefix !== '' ? null : $this->minimumRule($config);
            $field = $this->field($child, $config, $record, $root, $prefix, $website);
            if ($field === null) {
                return null;
            }
            if ($enabledBy !== null) {
                // Magento disables the field while the switch is off and still posts its value.
                $field['enabledBy'] = 'product_' . $enabledBy;
                $field['omitUntouched'] = false;
            }
            if ($minimumFrom !== null) {
                $field['minimumFrom'] = 'product_' . $minimumFrom;
            }
            if ($stock !== null) {
                $field['hidden'] = empty($record['stock_data']['manage_stock']);
            }
            if ($binding !== null) {
                $field['disabledBy'] = 'product_' . $binding;
                $field['initiallyDisabledBy'] = (string) ($record[$binding] ?? '0') === '0';
                $field['omitUntouched'] = false;
            }
            if ($stock !== null || $weightSwitch || ($website && !$field['disabled']) || $field['type'] === 'date') {
                $field['replacesPreserved'] = $field['name'];
            }
            if ($field['type'] === 'date' && !$root && !$this->isAttribute($product, $field['scope'])) {
                // A date another module keeps outside the product's attributes reaches its code only as posted:
                // Magento's element always posts it, in its own format.
                $posted = UiDateFormat::posted($config);
                if ($posted === null) {
                    return $this->rejectField($child, (string) ($config['component'] ?? ''), 'date', 'date-format');
                }
                $field['postDateFormat'] = $posted;
                $field['omitUntouched'] = false;
            }
            if ($weightSwitch) {
                $field['omitUntouched'] = false;
            }
            if ($category) {
                $field['categorySelector'] = true;
            }
            if ($category && !$field['disabled']) {
                $field['replacesPreserved'] = $field['name'];
                $field['omitEmptySentinel'] = true;
                $field['omitUntouched'] = false;
            }
            $fields[] = $field;
        }

        return $fields;
    }

    /**
     * Magento's "Use Config Settings" pair: a Yes/No field and a `use_config_<field>` checkbox beside it in one group.
     * Gift messages, gift wrapping and returns use it. The native control is one select whose third choice stands
     * for the checkbox, and the form posts both values as Magento's does.
     *
     * @param UiComponentInterface $group
     * @param array $config
     * @return array{0: UiComponentInterface, 1: array, 2: array}|null the value field, its and the flag's configuration
     */
    private function useConfigPair(UiComponentInterface $group, array $config): ?array
    {
        $children = $group->getChildComponents();
        if (count($children) !== 2 || !empty($config['dataScope'])
            || !in_array(
                $config['component'] ?? '',
                ['', 'uiComponent', 'Magento_Ui/js/form/components/group'],
                true
            )
            || array_filter(array_intersect_key($config, array_flip(['imports', 'exports', 'links', 'listens'])))
        ) {
            return null;
        }
        $value = null;
        foreach ($children as $name => $child) {
            if (!str_starts_with((string) $name, 'use_config_')) {
                $value = $child;
            }
        }
        $code = (string) $value?->getName();
        $flag = $children['use_config_' . $code] ?? null;
        if (!$value instanceof Field || !$flag instanceof Field || $value->getChildComponents()
            || $flag->getChildComponents()
        ) {
            return null;
        }
        $valueConfig = $this->extensions->configuration($value);
        $flagConfig = $this->extensions->configuration($flag);
        $binary = static fn (array $settings): bool => (string) ($settings['valueMap']['true'] ?? '') === '1'
            && (string) ($settings['valueMap']['false'] ?? '') === '0';
        $imports = static fn (array $settings): array => array_diff_key(
            (array) ($settings['imports'] ?? []),
            ['__disableTmpl' => true]
        );
        $exports = array_diff_key((array) ($flagConfig['exports'] ?? []), ['__disableTmpl' => true]);
        $flagComponent = (string) ($flagConfig['component'] ?? '');
        // A flag component other than the stock checkbox exposes a property that disables the value field.
        $disables = $this->useConfigFlags[$flagComponent]['disables'] ?? null;
        $valueComponent = (string) ($valueConfig['component'] ?? '');
        $stockPair = $valueComponent === 'Magento_Ui/js/form/element/single-checkbox-use-config'
            && in_array($flagComponent, ['', 'Magento_Ui/js/form/element/single-checkbox'], true)
            && $exports === ['checked' => '${$.parentName}.' . $code . ':isUseConfig']
            && !$imports($valueConfig);
        $flagPair = is_string($disables) && $disables !== ''
            && $valueComponent === 'Magento_Ui/js/form/element/single-checkbox' && !$exports
            && $imports($valueConfig) === ['disabled' => '${$.parentName}.use_config_' . $code . ':' . $disables];
        if ((!$stockPair && !$flagPair)
            || ($valueConfig['dataScope'] ?? $code) !== $code
            || ($flagConfig['dataScope'] ?? '') !== 'use_config_' . $code
            || !in_array($valueConfig['formElement'] ?? '', ['select', 'checkbox'], true)
            || ($flagConfig['formElement'] ?? '') !== 'checkbox'
            || !$binary($valueConfig) || !$binary($flagConfig)
            || $imports($flagConfig) !== ['disabled' => '${$.parentName}.' . $code . ':isUseDefault']
            || array_filter(
                array_intersect_key($valueConfig, array_flip(['exports', 'links', 'listens', 'switcherConfig']))
            )
            || array_filter(array_intersect_key($flagConfig, array_flip(['links', 'listens', 'switcherConfig'])))
            || (isset($valueConfig['visible']) && !$valueConfig['visible'])
            || (isset($flagConfig['visible']) && !$flagConfig['visible'])
        ) {
            return null;
        }

        return [$value, $valueConfig, $flagConfig];
    }

    /**
     * Adobe Commerce gift card information pairs: a value of any kind and a plain `use_config_<field>` checkbox whose
     * `checked` state disables it. Magento posts both, the value also while it is disabled.
     *
     * @param UiComponentInterface $group
     * @param array $config
     * @return array{0: UiComponentInterface, 1: array, 2: array, 3: bool}|null the value field, its configuration
     *     without the import, the flag's configuration, and whether the value is a Yes/No switch
     */
    private function checkedPair(UiComponentInterface $group, array $config): ?array
    {
        $children = $group->getChildComponents();
        if (count($children) !== 2 || !empty($config['dataScope'])
            || !in_array(
                $config['component'] ?? '',
                ['', 'uiComponent', 'Magento_Ui/js/form/components/group'],
                true
            )
            || array_filter(array_intersect_key($config, array_flip(['imports', 'exports', 'links', 'listens'])))
        ) {
            return null;
        }
        $flagName = '';
        foreach (array_keys($children) as $name) {
            if (str_starts_with((string) $name, 'use_config_')) {
                $flagName = (string) $name;
            }
        }
        $code = substr($flagName, strlen('use_config_'));
        $value = $children[$code] ?? null;
        $flag = $children[$flagName] ?? null;
        if ($code === '' || !$value || !$flag instanceof Field || $value->getChildComponents()
            || $flag->getChildComponents()
        ) {
            return null;
        }
        $valueConfig = $this->extensions->configuration($value);
        $flagConfig = $this->extensions->configuration($flag);
        $binary = static fn (array $settings): bool => (string) ($settings['valueMap']['true'] ?? '') === '1'
            && (string) ($settings['valueMap']['false'] ?? '') === '0';
        $imports = array_diff_key((array) ($valueConfig['imports'] ?? []), ['__disableTmpl' => true]);
        $active = ['imports', 'exports', 'links', 'listens', 'switcherConfig'];
        if ($imports !== ['disabled' => '${$.parentName}.' . $flagName . ':checked']
            || ($valueConfig['dataScope'] ?? '') !== $code || ($flagConfig['dataScope'] ?? '') !== $flagName
            || ($flagConfig['component'] ?? '') !== 'Magento_Ui/js/form/element/single-checkbox'
            || ($flagConfig['formElement'] ?? '') !== 'checkbox' || !$binary($flagConfig)
            || array_filter(array_intersect_key($flagConfig, array_flip($active)))
            || array_filter(
                array_intersect_key($valueConfig, array_flip(['exports', 'links', 'listens', 'switcherConfig']))
            )
            || (isset($valueConfig['visible']) && !$valueConfig['visible'])
            || (isset($flagConfig['visible']) && !$flagConfig['visible'])
            || !empty($flagConfig['disabled'])
        ) {
            return null;
        }
        unset($valueConfig['imports']);
        $switch = ($valueConfig['component'] ?? '') === 'Magento_Ui/js/form/element/single-checkbox';
        if ($switch && !$binary($valueConfig)) {
            return null;
        }
        if ($switch) {
            // Magento shows it as a switch whatever its element; the editor's Yes/No choice posts the same values.
            $valueConfig['formElement'] = 'checkbox';
        }

        return [$value, $valueConfig, $flagConfig, $switch];
    }

    /**
     * Build the editor field for a gift card information pair, with its "Use Config Settings" flag beside it.
     *
     * @param array $pair value field, its configuration, the flag's configuration, and whether it is a switch
     * @param array $record
     * @param string $prefix
     * @return array|null
     */
    private function checkedPairField(array $pair, array $record, string $prefix): ?array
    {
        [$value, $config, $flagConfig, $switch] = $pair;
        if ($switch) {
            return $this->useConfigField($value, $config, $record, $prefix);
        }
        // Magento's select without a caption shows its first choice for a missing value, and posts it.
        $field = $this->field($value, $config, $record, false, $prefix, false);
        if ($field === null) {
            return null;
        }
        $scope = $this->nestedScope($prefix, 'use_config_' . $value->getName());
        $flag = $record;
        foreach (explode('.', $scope) as $part) {
            $flag = is_array($flag) ? ($flag[$part] ?? null) : null;
        }
        if (!in_array((string) $flag, ['', '0', '1'], true)) {
            return null;
        }
        $field['configFlag'] = [
            'name' => 'product[' . str_replace('.', '][', $scope) . ']',
            'checked' => (string) $flag === '1',
            'label' => (string) ($flagConfig['description'] ?? $flagConfig['label'] ?? __('Use Config Settings')),
        ];
        $field['omitUntouched'] = false;

        return $field;
    }

    /**
     * Take the name of the switch a field's `disabled` import follows, dropping the import, or null when it has none.
     *
     * `disabled` imported as "not checked" from a switch of the same form, as gift card open amounts follow
     * "Open Amount". The import is replaced by the editor's own dependency.
     *
     * @param array $config
     * @return string|null
     */
    private function checkedImport(array &$config): ?string
    {
        $imports = array_diff_key((array) ($config['imports'] ?? []), ['__disableTmpl' => true]);
        if (count($imports) !== 1
            || !preg_match(
                '/\A!ns = \$\{ \$\.ns \}, index = ([a-z][a-z0-9_]*):checked\z/',
                (string) ($imports['disabled'] ?? ''),
                $match
            )
        ) {
            return null;
        }
        unset($config['imports']);
        return $match[1];
    }

    /**
     * Take the field a minimum rule compares against, dropping the rule, or null when the field has none.
     *
     * Magento's `greater-than-equals-to` rule pointing at another field of the product, such as the gift card open
     * amount range: the editor compares the two fields itself.
     *
     * @param array $config
     * @return string|null
     */
    private function minimumRule(array &$config): ?string
    {
        $rule = $config['validation']['greater-than-equals-to'] ?? null;
        if (!is_string($rule) || !preg_match("/\\A\\[name\\*='([a-z][a-z0-9_]*)'\\]\\z/", $rule, $match)) {
            return null;
        }
        unset($config['validation']['greater-than-equals-to']);
        return $match[1];
    }

    /**
     * Swap a module's aliased component for the stock one it behaves as, or null when its imports do not match.
     *
     * A module's component that behaves as a stock one for the imports declared with it under `componentAliases`, such
     * as Adobe Commerce's gift card weight.
     *
     * @param UiComponentInterface $field
     * @param array $config
     * @return array|null
     */
    private function alias(UiComponentInterface $field, array $config): ?array
    {
        $alias = $this->componentAliases[$config['component'] ?? ''] ?? null;
        if ($alias === null) {
            return $config;
        }
        $imports = array_diff_key((array) ($config['imports'] ?? []), ['__disableTmpl' => true]);
        $dropped = (array) ($alias['imports'] ?? []);
        if (!is_array($alias) || !is_string($alias['as'] ?? null)
            || ($alias['dataScope'] ?? null) !== ($config['dataScope'] ?? '')
            || array_intersect_assoc($imports, $dropped) != $dropped
        ) {
            $this->diagnostics->record('form-field-unsupported', [
                'component' => 'product_form', 'field' => (string) $field->getName(),
                'control' => (string) $config['component'],
            ]);
            return null;
        }
        $config['component'] = $alias['as'];
        $config['imports'] = array_diff_key((array) $config['imports'], $dropped);
        if (!array_diff_key($config['imports'], ['__disableTmpl' => true])) {
            unset($config['imports']);
        }
        return $config;
    }

    /**
     * Translate a "Use Config Settings" pair for a store-view form.
     *
     * The use-config pair of a store-view form, without its inheritance. Magento disables the value field while it
     * uses the default value and the caller supplies "Use Default Value".
     *
     * @param UiComponentInterface $group
     * @param array $record
     * @return array{code: string, field: array, inherited: bool}|false|null false when the group is not a pair at all,
     *     null when it is one the editor cannot reproduce
     */
    public function scopedUseConfigField(UiComponentInterface $group, array $record): array|false|null
    {
        $children = $group->getChildComponents();
        $flags = array_filter(
            array_keys($children),
            static fn ($name): bool => str_starts_with((string) $name, 'use_config_')
        );
        $flag = count($children) === 2 && count($flags) === 1 ? (string) reset($flags) : '';
        if ($flag === '' || !isset($children[substr($flag, strlen('use_config_'))])) {
            return false;
        }
        $pair = $this->useConfigPair($group, $this->extensions->configuration($group));
        $checked = $pair === null ? $this->checkedPair($group, $this->extensions->configuration($group)) : null;
        if ($checked !== null) {
            // Magento's store view edits this pair without "Use Default Value" and posts it as it is.
            $field = $this->checkedPairField($checked, $record, '');
            return $field === null ? null : [
                'code' => (string) $checked[0]->getName(), 'field' => $field, 'inherited' => false,
                'standalone' => true,
            ];
        }
        if ($pair === null) {
            $this->diagnostics->record('form-field-unsupported', [
                'component' => 'product_form', 'field' => $flag, 'control' => 'use-config pair',
            ]);
            return null;
        }
        [$value, $config] = $pair;
        $inherited = !empty($config['disabled']);
        $config['disabled'] = false;
        $field = $this->useConfigField($value, $config, $record, '');

        return $field === null
            ? null
            : ['code' => (string) $value->getName(), 'field' => $field, 'inherited' => $inherited];
    }

    /**
     * Build a Yes/No/Use Config Settings select for a use-config pair, posting the flag alongside the value.
     *
     * @param UiComponentInterface $value
     * @param array $config
     * @param array $record
     * @param string $prefix
     * @return array|null
     */
    private function useConfigField(
        UiComponentInterface $value,
        array $config,
        array $record,
        string $prefix
    ): ?array {
        $code = $value->getName();
        $labels = [];
        foreach ((array) ($config['options'] ?? []) as $option) {
            if (is_array($option) && isset($option['value'], $option['label'])) {
                $labels[(string) $option['value']] = (string) $option['label'];
            }
        }
        $config['options'] = [
            ['value' => '1', 'label' => $labels['1'] ?? (string) __('Yes')],
            ['value' => '0', 'label' => $labels['0'] ?? (string) __('No')],
            ['value' => '2', 'label' => $labels['2'] ?? (string) __('Use Config Settings')],
        ];
        $config['component'] = 'Magento_Ui/js/form/element/select';
        $config['formElement'] = 'select';
        unset($config['imports'], $config['default']);
        // Magento's checkbox, not a select: an unsaved product without a value posts "No", never the first choice,
        // so the select keeps a caption.
        $config['caption'] = (string) __('Please select');
        $field = $this->field($value, $config, $record, false, $prefix, false);
        if ($field === null) {
            return null;
        }
        $scope = $this->nestedScope($prefix, 'use_config_' . $code);
        $flag = $record;
        foreach (explode('.', $scope) as $part) {
            $flag = is_array($flag) ? ($flag[$part] ?? null) : null;
        }
        // Like Magento's checkbox, a record without a value starts unchecked.
        $current = (string) $field['value'] === '' ? '0' : (string) $field['value'];
        if (!in_array($current, ['0', '1'], true) || !in_array((string) $flag, ['', '0', '1'], true)) {
            return null;
        }
        // Magento keeps the disabled field's last value and posts it with the flag; its backend then ignores it.
        $field['useConfig'] = ['name' => 'product[' . str_replace('.', '][', $scope) . ']', 'value' => $current];
        $field['value'] = (string) $flag === '1' ? '2' : $current;
        $field['omitUntouched'] = false;

        return $field;
    }

    /**
     * Resolve a child's data scope against its parent's prefix, as a dotted path into the product record.
     *
     * @param string $prefix
     * @param string $scope
     * @return string
     */
    private function nestedScope(string $prefix, string $scope): string
    {
        if ($scope === '' || $scope === $prefix) {
            return $prefix;
        }

        return $prefix === '' || str_starts_with($scope, $prefix . '.') ? $scope : $prefix . '.' . $scope;
    }

    /**
     * Flatten a category tree's options into a list whose labels carry their parents' path.
     *
     * @param array $options
     * @return array<int, array{value: mixed, label: string}>
     */
    private function treeOptions(array $options): array
    {
        $result = [];
        $this->collectTreeOptions($options, '', $result);

        return $result;
    }

    /**
     * Append each numeric tree option and its nested `optgroup` children, prefixed with the parent path.
     *
     * @param array $options
     * @param string $parent
     * @param array $result
     * @return void
     */
    private function collectTreeOptions(array $options, string $parent, array &$result): void
    {
        foreach ($options as $option) {
            $label = $parent . (string) ($option['label'] ?? '');
            if (isset($option['value']) && ctype_digit((string) $option['value'])) {
                $result[] = ['value' => $option['value'], 'label' => $label];
            }
            $this->collectTreeOptions($option['optgroup'] ?? [], $label . ' / ', $result);
        }
    }

    /**
     * Build the "copy data to store view from" fields of a website's rows, shown while the website is checked.
     *
     * @param UiComponentInterface $rows
     * @param array $record
     * @param string $website
     * @return array|null
     */
    private function websiteCopyFields(UiComponentInterface $rows, array $record, string $website): ?array
    {
        $template = $rows->getChildComponents()['record'] ?? null;
        $controls = $template?->getChildComponents() ?? [];
        $choices = $controls['copy_from'] ?? null;
        $data = $record['copy_to_stores'][$website] ?? [];
        if (!$choices || !isset($controls['storeView'], $controls['copy_to']) || !is_array($data)
            || $rows->getData('config/imports/visible')
                !== '${$.namespace}.${$.namespace}.websites.' . $website . ':checked'
        ) {
            return null;
        }
        $options = $this->treeOptions($choices->getData('config/options') ?? []);
        $fields = [];
        foreach ($data as $index => $row) {
            if (!is_int($index) || !is_array($row) || !isset($row['storeView'], $row['copy_to'], $row['copy_from'])
                || !is_string($row['storeView'])
            ) {
                return null;
            }
            $prefix = 'copy_to_stores.' . $website . '.' . $index;
            $field = $this->field($choices, [
                'formElement' => 'select',
                'component' => 'Magento_Ui/js/form/element/select',
                'dataScope' => 'copy_from',
                'label' => __('Copy data to %1 from', $row['storeView']),
                'value' => $row['copy_from'],
                'options' => $options,
                'disabled' => true,
            ], [], false, $prefix, false);
            if ($field === null) {
                return null;
            }
            $field['condition'] = 'product_website_ids_' . $website;
            $field['omitUntouched'] = false;
            $fields[] = $field;
            foreach (['storeView', 'copy_to'] as $key) {
                if (!is_scalar($row[$key])) {
                    return null;
                }
                $field = $this->field($controls[$key], [
                    'formElement' => 'hidden',
                    'dataScope' => $key,
                    'value' => $row[$key],
                    'disabled' => true,
                ], [], false, $prefix, false);
                if ($field === null) {
                    return null;
                }
                $field['condition'] = 'product_website_ids_' . $website;
                $field['omitUntouched'] = false;
                $fields[] = $field;
            }
        }

        return $fields;
    }

    /**
     * Turn the quantity or stock status control into a plain field with its stock limits, or null when unknown.
     *
     * @param string $stock
     * @param array $config
     * @param bool $decimal
     * @return array|null
     */
    private function stockControl(string $stock, array $config, bool $decimal): ?array
    {
        $component = $config['component'] ?? '';
        if ($stock === 'qty') {
            if (!in_array($component, ['Magento_InventoryCatalogAdminUi/js/product/form/qty',
                'Magento_CatalogInventory/js/components/qty-validator-changer',
                'Magento_ConfigurableProduct/js/components/qty-configurable'], true)
                || ($config['dataScope'] ?? '') !== 'qty'
                || ($config['imports']['handleChanges'] ?? '')
                    !== '${$.provider}:data.product.stock_data.is_qty_decimal'
            ) {
                return null;
            }
            // Inventory's Quantity posts a quantity only when it differs from the starting one.
            $config['changedOnly'] = $component === 'Magento_InventoryCatalogAdminUi/js/product/form/qty';
            $config['validation']['less-than-equals-to'] = $decimal ? 99999999.9999 : 99999999;
            if (!$decimal) {
                $config['validation']['validate-integer'] = true;
            }
        } elseif (!in_array($component, ['Magento_InventoryCatalogAdminUi/js/product/form/stock-status',
            'Magento_Ui/js/form/element/select', ''], true)
            || ($config['dataScope'] ?? '') !== 'quantity_and_stock_status.is_in_stock'
            || ($config['imports']['visible'] ?? '') !== '${$.provider}:data.product.stock_data.manage_stock'
        ) {
            return null;
        }
        $config['component'] = '';
        $config['dataScope'] = $stock;
        unset($config['imports']);

        return $config;
    }

    /**
     * Translate one field for a store-view form, enabled and always posted, or null when unsupported.
     *
     * @param UiComponentInterface $field
     * @param array $record
     * @param bool $bundle
     * @return array|null
     */
    public function scopedField(UiComponentInterface $field, array $record, bool $bundle = false): ?array
    {
        $config = (array) $field->getData('config');
        $config['disabled'] = false;
        $binding = $bundle ? self::BUNDLE_BINDINGS[$field->getName()] ?? null : null;
        if ($binding !== null && !empty($config['imports'])
            && ((string) ($record[$binding] ?? '') !== '1' || !$this->removeBundleImport($config, $binding))
        ) {
            return null;
        }
        $translated = $this->field($field, $config, $record, false, '', false);
        if ($translated !== null) {
            $translated['omitUntouched'] = false;
        }

        return $translated;
    }

    /**
     * Translate a fieldset whose fields post at the form's root, or none when a section translator owns it.
     *
     * @param UiComponentInterface $group
     * @param array $source
     * @param Product $product
     * @return array|null
     */
    public function rootFields(UiComponentInterface $group, array $source, Product $product): ?array
    {
        $name = $group->getName();
        return isset($this->sectionTranslators[$name])
            ? [] : $this->translateRootFields($group, $source, $product);
    }

    /**
     * Translate a plain fieldset scoped to the form's root data, or null when it has behaviour the editor lacks.
     *
     * @param UiComponentInterface $group
     * @param array $source
     * @param Product $product
     * @return array|null
     */
    private function translateRootFields(UiComponentInterface $group, array $source, Product $product): ?array
    {
        $config = (array) $group->getData('config');
        $component = $config['component'] ?? $group->getData('js_config/component') ?? '';
        if (!in_array($component, ['', 'Magento_Ui/js/form/components/fieldset'], true)
            || !empty($config['template']) || !empty($config['switcherConfig'])
            || array_filter(
                array_intersect_key($config, array_fill_keys(['imports', 'exports', 'links', 'listens'], true))
            )
        ) {
            $this->diagnostics->record('form-group-unsupported', [
                'component' => 'product_form', 'group' => $group->getName(), 'control' => $component,
            ]);
            return null;
        }
        return $this->fields($group, $group->getName(), $source, true, $product);
    }

    /**
     * Check that a root-scoped field is a plain, stock-templated control whose name does not clash with the request.
     *
     * @param UiComponentInterface $field
     * @param array $config
     * @param string $scope
     * @param string $element
     * @return bool
     */
    private function isRootField(UiComponentInterface $field, array $config, string $scope, string $element): bool
    {
        $scope = strtolower($scope);
        $templates = ['', 'ui/form/field', 'ui/form/element/' . $element];
        $elements = ['', 'ui/form/element/' . $element];
        if ($element === 'checkbox') {
            $templates[] = 'ui/form/components/single/field';
            $elements[] = 'ui/form/components/single/checkbox';
            $elements[] = 'ui/form/components/single/switcher';
        }
        return $field instanceof Field && !str_contains($scope, '.') && $element !== 'wysiwyg'
            && !str_starts_with($scope, 'hyva_admin_') && !in_array($scope, self::RESERVED_ROOT_NAMES, true)
            && in_array($config['template'] ?? '', $templates, true)
            && in_array($config['elementTmpl'] ?? '', $elements, true)
            && empty($config['filterBy']) && empty($config['customEntry'])
            && ($element !== 'checkbox' || empty($config['multiple']));
    }

    /**
     * Translate the "Create Permanent Redirect for old URL" checkbox, posted only when checked and the URL key changed.
     *
     * @param UiComponentInterface $field
     * @return array|null
     */
    public function urlRedirect(UiComponentInterface $field): ?array
    {
        $config = (array) $field->getData('config');
        $imports = $config['imports'] ?? [];
        if (($config['component'] ?? '') !== 'Magento_Catalog/js/components/url-key-handle-changes'
            || ($config['dataScope'] ?? '') !== 'url_key_create_redirect'
            || ($config['formElement'] ?? '') !== 'checkbox'
            || ($imports['urlKey'] ?? '') !== '${ $.provider }:data.product.url_key'
            || ($imports['handleChanges'] ?? '') !== $imports['urlKey']
            || ($imports['handleUseDefault'] ?? '') !== '${ $.parentName }.url_key:isUseDefault'
            || array_diff(array_keys($imports), ['urlKey', 'handleChanges', 'handleUseDefault', '__disableTmpl'])
        ) {
            return null;
        }

        $config['component'] = 'Magento_Ui/js/form/element/single-checkbox';
        $config['label'] = $config['description'] ?? __('Create Permanent Redirect for old URL');
        $config['disabled'] = true;
        unset($config['imports']);
        $translated = $this->field($field, $config, [], false, '', true);
        if ($translated !== null) {
            $translated['redirectWhenChanged'] = true;
            $translated['omitUnchecked'] = true;
            $translated['omitUntouched'] = false;
        }

        return $translated;
    }

    /**
     * Drop a bundle field's `disabled` import from its dynamic-type switch, or report false when it imports more.
     *
     * @param array $config
     * @param string $binding
     * @return bool
     */
    private function removeBundleImport(array &$config, string $binding): bool
    {
        $imports = $config['imports'] ?? [];
        if (array_diff(array_keys($imports), ['disabled', '__disableTmpl'])
            || ($imports['disabled'] ?? '') !== 'ns = ${ $.ns }, index = ' . $binding . ':checked'
        ) {
            return false;
        }
        unset($config['imports']);
        return true;
    }

    /**
     * Translate one form element into an editor field with its value, options and rules, or null when unsupported.
     *
     * @param UiComponentInterface $field
     * @param array $config
     * @param array $record
     * @param bool $root
     * @param string $prefix
     * @param bool $configuredValue
     * @return array|null
     */
    private function field(
        UiComponentInterface $field,
        array $config,
        array $record,
        bool $root,
        string $prefix,
        bool $configuredValue
    ): ?array {
        $prepared = $this->extensions->prepareField($config);
        if ($prepared === null) {
            return $this->rejectField(
                $field,
                (string) ($config['component'] ?? ''),
                (string) ($config['formElement'] ?? ''),
                'presentation'
            );
        }
        $config = $prepared;
        $scope = $this->nestedScope($prefix, (string) ($config['dataScope'] ?? $field->getName()));
        $element = (string) ($config['formElement'] ?? '');
        $component = (string) ($config['component'] ?? ($root ? $field->getData('js_config/component') : ''));
        $validation = array_filter((array) ($config['validation'] ?? []));
        $noUtf8mb4 = $element === 'wysiwyg' && isset($validation['validate-no-utf8mb4-characters']);
        if ($noUtf8mb4) {
            unset($validation['validate-no-utf8mb4-characters']);
            $validation['validate-wysiwyg-content-characters'] = true;
        }
        $supportedRules = ['required-entry', 'max_text_length', 'validate-zero-or-greater',
            'validate-number', 'validate-digits', 'validate-integer', 'less-than-equals-to',
            'validate-trailing-hyphen', 'no-marginal-whitespace'];
        if ($element === 'wysiwyg') {
            $supportedRules[] = 'validate-wysiwyg-content-characters';
        }
        if ($element === 'date') {
            $supportedRules[] = 'validate-date';
        }
        $editable = $element === 'hidden' || !empty($config['visible']) || !isset($config['visible']);
        $fixedComponent = $root ? null : (self::EXISTING_PRODUCT_FIELDS[$scope] ?? null);
        $standard = in_array($component, self::STANDARD_COMPONENTS[$element] ?? [], true)
            || $component === $fixedComponent;
        $nativeTemplate = $config['nativePresentation']['nativeTemplate'] ?? (!$standard
            && isset(self::STANDARD_COMPONENTS[$element]) && $element !== 'hidden'
            ? $this->extensions->template($component, $config)
            : null);
        $extensionValidation = $this->extensions->validation($element, $validation, $supportedRules);
        $unsupportedRules = array_diff(array_keys($validation), $supportedRules);
        if (!preg_match('/\A[a-zA-Z0-9_]+(?:\.[a-zA-Z0-9_]+)*\z/', $scope)
            || ($root && !$this->isRootField($field, $config, $scope, $element))
            || (!$standard && $nativeTemplate === null)
            || $extensionValidation === null
            || !empty($config['switcherConfig'])
            || !empty($config['exports'])
            || !empty($config['links'])
            || !empty($config['listens'])
            || (!empty($config['imports']) && ($root || $scope !== 'weight'))
            || ($element === 'wysiwyg' && isset($validation['max_text_length']))
            || ($element === 'date'
                && (!empty($config['options']['showsTime']) || !empty($config['options']['timeOnly'])))
        ) {
            $this->diagnostics->record('form-field-unsupported', [
                'component' => 'product_form', 'field' => $field->getName(),
                'control' => $component, 'fieldType' => $element, 'validator' => reset($unsupportedRules) ?: '',
            ]);
            return null;
        }
        $parts = explode('.', $scope);
        $current = $record;
        foreach ($parts as $part) {
            $current = is_array($current) ? ($current[$part] ?? null) : null;
        }
        if ($configuredValue) {
            $current = $config['value'] ?? null;
        }
        $value = $current ?? $config['value'] ?? $config['default'] ?? '';
        $rejected = fn (string $detail): ?array => $this->rejectField($field, $component, $element, $detail);
        if ($element === 'date' && (string) $value !== '') {
            // Magento's date element reads its own posted format, or `y-MM-dd` with anything after the date.
            $posted = UiDateFormat::posted($config);
            $iso = is_scalar($value) && $posted !== null ? UiDateFormat::toIso((string) $value, $posted) : null;
            if ($iso === null && (!is_scalar($value)
                || !preg_match('/\A(\d{4}-\d{2}-\d{2})(?:[ T].*)?\z/', (string) $value, $date))
            ) {
                return $rejected('date-value');
            }
            $value = $iso ?? $date[1];
        }
        if (!is_scalar($value) && $element !== 'multiselect') {
            return $rejected('value');
        }
        if (!$editable) {
            return $rejected('hidden');
        }
        if ($element === 'checkbox' && !isset($config['valueMap']['true'], $config['valueMap']['false'])) {
            return $rejected('value-map');
        }
        $options = (array) ($config['options'] ?? []);
        $firstOption = false;
        if ($element === 'multiselect') {
            // Magento's multiselect takes the source's empty option as its caption, which it never lists.
            $options = array_values(array_filter($options, static fn (mixed $option): bool =>
                !is_array($option) || !array_key_exists('value', $option)
                || !in_array($option['value'], [null, ''], true)));
        }
        if (in_array($element, ['select', 'multiselect'], true)) {
            $optionValues = $this->optionValues($options);
            $selected = $element === 'multiselect' && !is_array($value)
                ? explode(',', (string) $value)
                : (array) $value;
            if ($optionValues === null) {
                return $rejected('options');
            }
            if (array_diff(array_filter(array_map('strval', $selected), 'strlen'), $optionValues)) {
                return $rejected('value-not-an-option');
            }
            if ($element === 'select' && (string) $value === '') {
                // Magento's select without a caption shows its first option for a missing value, and the form posts it.
                $value = SelectInitialValue::resolve($value, $config, $options);
                $firstOption = (string) $value !== '';
            }
            if ($element === 'select' && (string) $value === '' && !in_array('', $optionValues, true)) {
                array_unshift(
                    $options,
                    ['value' => '', 'label' => (string) ($config['caption'] ?? __('Please select'))]
                );
            }
        }

        return [
            'id' => $root ? 'product-root-' . $scope : 'product_' . implode('_', $parts),
            'scope' => $scope,
            'scopeLabel' => (string) ($config['scopeLabel'] ?? ''),
            'name' => $root ? $scope : 'product[' . implode('][', $parts) . ']',
            'rootField' => $root,
            'label' => (string) ($config['label'] ?? ''),
            'notice' => (string) ($config['notice'] ?? ''),
            // A short prefix such as the currency symbol of a price, shown as the design's input addon.
            'addBefore' => $element === 'input' && is_string($config['addbefore'] ?? null)
                && mb_strlen($config['addbefore']) <= 4
                ? $config['addbefore'] : '',
            // A short suffix such as the weight unit, shown as an addon after the input.
            'addAfter' => $element === 'input' && is_string($config['addafter'] ?? null)
                && mb_strlen($config['addafter']) <= 6
                ? $config['addafter'] : '',
            'type' => $element,
            'value' => $value,
            // Magento's single checkbox posts its default or its unchecked value for a missing value (Adobe Commerce's
            // "Set Product as New" posts is_new=0), so a checkbox is never left out.
            'omitUntouched' => $element === 'date' || !empty($config['changedOnly'])
                || (!$firstOption && $current === null && $element !== 'checkbox'
                    && ((!$root && !in_array($element, ['input', 'textarea'], true))
                    || !isset($config['value']) && !isset($config['default']))),
            // What Magento's form posts for the field left untouched: its stored value as the data source holds it
            // (a date in Magento's own format), else its default or empty. An empty multiselect posts nothing.
            'untouchedValue' => $element === 'multiselect' || !empty($config['changedOnly']) ? null
                : (is_scalar($current) ? (string) $current
                    : (is_scalar($config['default'] ?? null) ? (string) $config['default'] : '')),
            'options' => $options,
            'valueMap' => (array) ($config['valueMap'] ?? []),
            'mask' => $component === 'Magento_Catalog/js/components/import-handler' && !empty($config['allowImport'])
                ? (string) ($config['mask'] ?? '')
                : '',
            'autoImportIfEmpty' => !empty($config['autoImportIfEmpty']),
            'disabled' => !empty($config['disabled']),
            'required' => !empty($validation['required-entry']) || !empty($config['required']),
            'validation' => $validation,
            'allowImages' => (bool) ($config['wysiwygConfigData']['add_images'] ?? true),
            'pageBuilder' => $element === 'wysiwyg' && $this->usesPageBuilder($config),
            'visualMode' => $element === 'wysiwyg' && $this->wysiwyg->isEnabled() && !$this->usesPageBuilder($config)
                ? ($this->wysiwyg->isHidden() ? 'optional' : 'default')
                : '',
            'allowUtf8mb4' => !$noUtf8mb4 && ($config['validationParams']['allowUtf8mb4'] ?? false) === true,
        ] + ($config['nativePresentation'] ?? []) + $extensionValidation
            + ($nativeTemplate !== null ? ['nativeTemplate' => $nativeTemplate] : []);
    }

    /**
     * Check whether a top-level data scope is one of the product's EAV attributes.
     *
     * @param Product $product
     * @param string $scope
     * @return bool
     */
    private function isAttribute(Product $product, string $scope): bool
    {
        return !str_contains($scope, '.') && (bool) $product->getResource()->getAttribute($scope);
    }

    /**
     * Names the field and why the editor cannot show its value, for the developer fallback report.
     *
     * @param UiComponentInterface $field
     * @param string $component
     * @param string $element
     * @param string $detail
     * @return array|null always null, so callers can return it directly
     */
    private function rejectField(
        UiComponentInterface $field,
        string $component,
        string $element,
        string $detail
    ): ?array {
        $this->diagnostics->record('form-field-unsupported', [
            'component' => 'product_form', 'field' => (string) $field->getName(),
            'control' => $component, 'fieldType' => $element, 'detail' => $detail,
        ]);
        return null;
    }

    /**
     * Check whether a WYSIWYG field edits with Page Builder: installed, enabled, and not turned off for it.
     *
     * @param array $config
     * @return bool
     */
    private function usesPageBuilder(array $config): bool
    {
        return $this->pageBuilderEnabled()
            && ($config['wysiwygConfigData']['is_pagebuilder_enabled'] ?? true);
    }

    /**
     * Check whether Page Builder is installed and enabled in the configuration.
     *
     * @return bool
     */
    private function pageBuilderEnabled(): bool
    {
        return $this->modules->isEnabled('Magento_PageBuilder')
            && $this->config->isSetFlag('cms/pagebuilder/enabled');
    }

    /**
     * List the option values of a select as strings, one level of option groups included, or null when malformed.
     *
     * @param array $options
     * @param bool $mayGroup
     * @return string[]|null
     */
    private function optionValues(array $options, bool $mayGroup = true): ?array
    {
        $values = [];
        foreach ($options as $option) {
            if (!is_array($option) || !isset($option['label'], $option['value'])) {
                return null;
            }
            if (is_scalar($option['value'])) {
                $values[] = (string) $option['value'];
                continue;
            }
            $nested = $mayGroup && is_array($option['value']) ? $this->optionValues($option['value'], false) : null;
            if ($nested === null) {
                return null;
            }
            $values = [...$values, ...$nested];
        }

        return $values;
    }

    /**
     * List a component's children by their configured sort order, keeping their names as keys.
     *
     * @param UiComponentInterface $element
     * @return array<string, UiComponentInterface>
     */
    private function ordered(UiComponentInterface $element): array
    {
        $components = $element->getChildComponents();
        uasort($components, static fn (UiComponentInterface $a, UiComponentInterface $b): int =>
            (int) $a->getData('config/sortOrder') <=> (int) $b->getData('config/sortOrder'));

        return $components;
    }
}
