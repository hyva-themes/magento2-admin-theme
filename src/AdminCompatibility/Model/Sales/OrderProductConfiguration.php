<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Magento\Catalog\Api\Data\ProductCustomOptionInterface as Option;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Block\Adminhtml\Product\Composite\Fieldset;
use Magento\Catalog\Block\Adminhtml\Product\Composite\Fieldset\Options;
use Magento\Catalog\Block\Product\View\Options\Type\Date as DateOption;
use Magento\Catalog\Block\Product\View\Options\Type\File as FileOption;
use Magento\Catalog\Helper\Product\ConfigurationPool;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Type;
use Magento\ConfigurableProduct\Block\Adminhtml\Product\Composite\Fieldset\Configurable;
use Magento\ConfigurableProduct\Helper\Data as ConfigurableData;
use Magento\ConfigurableProduct\Model\ConfigurableAttributeData;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable as ConfigurableType;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Wishlist\Model\Item as WishlistItem;

class OrderProductConfiguration
{
    private const OPTION_TYPES = [
        Option::OPTION_TYPE_FIELD => 'text',
        Option::OPTION_TYPE_AREA => 'textarea',
        Option::OPTION_TYPE_DROP_DOWN => 'select',
        Option::OPTION_TYPE_RADIO => 'radio',
        Option::OPTION_TYPE_CHECKBOX => 'checkbox',
        Option::OPTION_TYPE_MULTIPLE => 'multiselect',
        Option::OPTION_TYPE_DATE => 'date',
        Option::OPTION_TYPE_DATE_TIME => 'date_time',
        Option::OPTION_TYPE_TIME => 'time',
        Option::OPTION_TYPE_FILE => 'file',
    ];
    private const DATE_TYPES = ['date', 'date_time', 'time'];

    /**
     * @param ProductRepositoryInterface $products
     * @param ProcessorFactory $updates
     * @param LegacyLayoutFactory $layouts
     * @param ConfigurableData $variants
     * @param ConfigurableAttributeData $attributes
     * @param ConfigurationPool $configurations
     * @param StoreManagerInterface $stores
     * @param PriceCurrencyInterface $currency
     * @param OrderDateOptions $dates
     * @param OrderFileOptions $files
     * @param OrderCompositeConfigurationInterface[] $composites keyed by product type
     */
    public function __construct(
        private readonly ProductRepositoryInterface $products,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly ConfigurableData $variants,
        private readonly ConfigurableAttributeData $attributes,
        private readonly ConfigurationPool $configurations,
        private readonly StoreManagerInterface $stores,
        private readonly PriceCurrencyInterface $currency,
        private readonly OrderDateOptions $dates,
        private readonly OrderFileOptions $files,
        private readonly array $composites = []
    ) {
    }

    /**
     * Check whether the order's product picker should offer to configure this product before adding it.
     *
     * @param Product $product
     * @return bool
     */
    public function candidate(Product $product): bool
    {
        return $this->supportedType($product)
            && ($this->composite((string) $product->getTypeId()) || $product->getHasOptions()
                || $product->canConfigure());
    }

    /**
     * Check whether the product is simple, virtual, configurable or a type with a declared composite configuration.
     *
     * @param Product $product
     * @return bool
     */
    private function supportedType(Product $product): bool
    {
        $type = (string) $product->getTypeId();
        return $this->composite($type) !== null
            || in_array($type, [Type::TYPE_SIMPLE, Type::TYPE_VIRTUAL, ConfigurableType::TYPE_CODE], true);
    }

    /**
     * Check whether the editor can configure the product: a supported type with only custom options it can show.
     *
     * @param Product $product
     * @return bool
     */
    public function accepts(Product $product): bool
    {
        if (!$this->supportedType($product)) {
            return false;
        }
        foreach ((array) $product->getOptions() as $option) {
            if (!$option instanceof Option || !isset(self::OPTION_TYPES[$option->getType()])) {
                return false;
            }
        }
        return !$product->getHasOptions() || $product->getOptions()
            || $this->composite((string) $product->getTypeId())
            || $product->getTypeId() === ConfigurableType::TYPE_CODE;
    }

    /**
     * Check whether the editor can reconfigure a quote item, its composite type included.
     *
     * @param Item $item
     * @return bool
     */
    public function acceptsItem(Item $item): bool
    {
        $product = $item->getProduct();
        $composite = $this->composite((string) $product->getTypeId());
        return $this->accepts($product) && (!$composite || $composite->acceptsItem($item));
    }

    /**
     * Load a product the editor can configure in the quote's store and website, or null when there is none.
     *
     * @param int $id
     * @param Quote $quote
     * @return Product|null
     */
    public function find(int $id, Quote $quote): ?Product
    {
        try {
            $product = $this->products->getById($id, false, (int) $quote->getStoreId());
        } catch (NoSuchEntityException) {
            return null;
        }
        return $product instanceof Product && $this->accepts($product)
            && in_array((int) $quote->getStore()->getWebsiteId(), array_map('intval', $product->getWebsiteIds()), true)
            ? $product : null;
    }

    /**
     * Build the product's configuration form (custom options, variants, composite choices), or null when unsupported.
     *
     * @param Product $product
     * @param Quote $quote
     * @param ThemeInterface $theme
     * @param DataObject|null $saved
     * @return array|null
     */
    public function prepare(
        Product $product,
        Quote $quote,
        ThemeInterface $theme,
        ?DataObject $saved = null
    ): ?array {
        if (!$this->accepts($product) || !$this->candidate($product)) {
            return null;
        }
        $type = (string) $product->getTypeId();
        $composite = $this->composite($type);
        $store = $this->stores->getStore()->getId();
        $this->stores->setCurrentStore($quote->getStoreId());
        try {
            $update = $this->updates->create(
                ['theme' => $theme, 'cacheSuffix' => 'hyva_order_product_configuration']
            );
            $update->load(
                ['CATALOG_PRODUCT_COMPOSITE_CONFIGURE', 'catalog_product_view_type_' . $product->getTypeId()]
            );
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            $name = 'product.composite.fieldset';
            $fieldset = $layout->getBlock($name);
            $options = $layout->getBlock($name . '.options');
            $variant = $layout->getBlock($name . '.configurable');
            $children = [$name . '.options', $name . '.qty'];
            if ($composite || $type === ConfigurableType::TYPE_CODE) {
                $children[] = $name . '.' . $type;
            }
            if (!$this->matches($fieldset, Fieldset::class)
                || !($this->matches($options, Options::class)
                    && $options->getTemplate() === 'Magento_Catalog::catalog/product/composite/fieldset/options.phtml')
                || array_diff($layout->getChildNames($name), $children)
                || array_diff($layout->getChildNames($name . '.options'), array_map(
                    static fn (string $type): string => $name . '.options.' . $type,
                    ['default', 'text', 'file', 'select', 'date', 'js']
                ))
            ) {
                return null;
            }
            $compositeOptions = $composite ? $composite->prepare($product, $quote, $layout, $saved) : [];
            if ($compositeOptions === null) {
                return null;
            }
            $variantChoices = ['variants' => [], 'variantAttributes' => []];
            if ($type === ConfigurableType::TYPE_CODE) {
                if (!$this->matches($variant, Configurable::class)
                    || $variant->getTemplate()
                        !== 'Magento_ConfigurableProduct::catalog/product/composite/fieldset/configurable.phtml'
                    || $layout->getChildNames($name . '.configurable')) {
                    return null;
                }
                $variantChoices = $this->combinations($variant->setProduct($product), $product, $saved);
                if (!$variantChoices['variants']) {
                    return null;
                }
            }
            $fields = $this->options($options->setProduct($product), $quote, $saved);
            return $fields !== null && ($fields || $variantChoices['variants'] || $composite)
                ? $variantChoices + ['options' => $fields, 'type' => $type, 'composite' => $compositeOptions,
                    'hasFiles' => (bool) array_filter($fields, static fn (array $field): bool => isset($field['file']))]
                : null;
        } finally {
            $this->stores->setCurrentStore($store);
        }
    }

    /**
     * Collect the files a wishlist item's file options hold, for adding the item to the order.
     *
     * @param Product $product
     * @param WishlistItem $item
     * @param DataObject $request
     * @return array|null
     */
    public function wishlistFiles(Product $product, WishlistItem $item, DataObject $request): ?array
    {
        return $this->files->wishlistFiles((array) $product->getOptions(), $item, $request);
    }

    /**
     * Validate the submitted choices against the prepared configuration and build Magento's buy request from them.
     *
     * @param array $configuration
     * @param array $submitted
     * @param array $uploads
     * @param int|null $itemId
     * @return array
     * @throws InputException
     */
    public function payload(
        array $configuration,
        array $submitted,
        array $uploads = [],
        ?int $itemId = null
    ): array {
        $composite = $this->composite($configuration['type']);
        $fields = array_fill_keys($composite?->fields() ?? [], true);
        if (array_diff_key($submitted, $fields + array_fill_keys(['options', 'variation_id', 'remove_files'], true))) {
            throw new InputException(__('The available product choices changed. Open the configuration again.'));
        }
        $options = $submitted['options'] ?? [];
        if (!is_array($options) || array_diff_key($options, $configuration['options'])) {
            throw new InputException(__('The available product choices changed. Open the configuration again.'));
        }
        $payload = $this->files->payload(
            $configuration['options'],
            $uploads,
            $submitted['remove_files'] ?? [],
            $itemId
        );
        foreach ($configuration['options'] as $id => $option) {
            $value = $options[$id] ?? null;
            if (isset($option['file'])) {
                if (array_key_exists($id, $options)) {
                    throw new InputException(__('Choose a file for %1.', $option['label']));
                }
                continue;
            }
            if (isset($option['date'])) {
                $value = $this->dates->payload($option['date'], $value, $option['required'], $option['label']);
                if ($value !== null) {
                    $payload['options'][$id] = $value;
                }
                continue;
            }
            if ($value === null || $value === '' || $value === []) {
                if ($option['required']) {
                    throw new InputException(__('Choose a value for %1.', $option['label']));
                }
                continue;
            }
            if (!$this->validOption($value, $option)) {
                throw new InputException(__('Enter a valid value for %1.', $option['label']));
            }
            $payload['options'][$id] = $value;
        }
        $variant = $submitted['variation_id'] ?? null;
        if ($configuration['variants'] || $variant !== null) {
            if (!is_string($variant) || !isset($configuration['variants'][$variant])) {
                throw new InputException(__('Select an available variant.'));
            }
            $payload['super_attribute'] = $configuration['variants'][$variant]['attributes'];
        }
        if ($uploads && $itemId !== null) {
            $payload['options']['files_prefix'] = "item_{$itemId}_";
        }
        return $payload + ($composite ? $composite->payload(
            $configuration['composite'],
            array_intersect_key($submitted, $fields)
        ) : []);
    }

    /**
     * List a quote item's chosen options as plain label and value lines, without duplicates.
     *
     * @param Item $item
     * @return array<int, array{label: string, value: string}>
     */
    public function summarize(Item $item): array
    {
        $store = $this->stores->getStore()->getId();
        $this->stores->setCurrentStore($item->getQuote()->getStoreId());
        try {
            $options = $this->configurations->getByProductType($item->getProductType())->getOptions($item);
            if ($item->getProductType() === ConfigurableType::TYPE_CODE) {
                $product = $item->getProduct();
                $options = array_merge(
                    $options,
                    $product->getTypeInstance()->getOrderOptions($product)['attributes_info'] ?? []
                );
            }
        } finally {
            $this->stores->setCurrentStore($store);
        }
        $summary = [];
        foreach ($options as $option) {
            if (!isset($option['label'], $option['value'])) {
                continue;
            }
            $values = array_filter((array) $option['value'], 'is_scalar');
            $line = [
                'label' => (string) $option['label'],
                'value' => implode(', ', array_map(static fn (mixed $value): string =>
                    // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode the saved option markup for display as plain text.
                    html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8'), $values)),
            ];
            // Magento's configurable plugin on the catalog configuration helper already lists the chosen attributes.
            $summary[$line['label'] . "\0" . $line['value']] = $line;
        }
        return array_values($summary);
    }

    /**
     * Build the custom option fields with their values, fees and saved choices, or null when a renderer is customised.
     *
     * @param Options $block
     * @param Quote $quote
     * @param DataObject|null $saved
     * @return array<int, array>|null
     */
    private function options(Options $block, Quote $quote, ?DataObject $saved): ?array
    {
        $selected = (array) $saved?->getOptions();
        $options = [];
        foreach ((array) $block->getOptions() as $option) {
            $type = self::OPTION_TYPES[$option->getType()];
            $id = (int) $option->getOptionId();
            $values = [];
            foreach ((array) $option->getValues() as $value) {
                $values[(int) $value->getOptionTypeId()] = (string) $value->getTitle() . $this->fee($value, $quote);
            }
            $value = $selected[$id] ?? '';
            if (in_array($type, ['checkbox', 'multiselect'], true)) {
                $value = is_array($value) ? array_map('strval', $value) : explode(',', (string) $value);
            }
            $field = [
                'type' => $type, 'label' => (string) $option->getTitle(), 'required' => (bool) $option->getIsRequire(),
                'limit' => (int) $option->getMaxCharacters(), 'values' => $values, 'selected' => $value,
                'fee' => $values ? '' : $this->fee($option, $quote),
            ];
            if ($type === 'file') {
                $renderer = $block->getChildBlock('file');
                if (!$this->matches($renderer, FileOption::class)
                    || $renderer->getTemplate()
                        !== 'Magento_Catalog::catalog/product/composite/fieldset/options/type/file.phtml'
                    || ($field['file'] = $this->files->prepare($option, $selected[$id] ?? null)) === null
                ) {
                    return null;
                }
            } elseif (in_array($type, self::DATE_TYPES, true)) {
                $renderer = $block->getChildBlock('date');
                if (!$this->matches($renderer, DateOption::class)
                    || $renderer->getTemplate()
                        !== 'Magento_Catalog::catalog/product/composite/fieldset/options/type/date.phtml'
                    || ($field['date'] = $this->dates->prepare($type, $selected[$id] ?? null)) === null
                ) {
                    return null;
                }
            }
            $options[$id] = $field;
        }
        return $options;
    }

    /**
     * List the salable variants by their attribute values, and the attribute choices when every variant is unique.
     *
     * @param Configurable $block
     * @param Product $product
     * @param DataObject|null $saved
     * @return array{variants: array, variantAttributes: array}
     */
    private function combinations(Configurable $block, Product $product, ?DataObject $saved): array
    {
        $products = $block->getAllowProducts();
        $data = $this->variants->getOptions($product, $products);
        $attributes = $this->attributes->getAttributesData($product, $data)['attributes'];
        $labels = array_map(
            static fn (array $attribute): array => array_column($attribute['options'], 'label', 'id'),
            $attributes
        );
        $selected = array_map('strval', (array) $saved?->getSuperAttribute());
        $variants = $combinations = [];
        foreach ($products as $child) {
            if (!$child->isSalable()) {
                continue;
            }
            $id = $child->getId();
            $values = array_intersect_key($data['index'][$id] ?? [], $attributes);
            if (!$attributes || count($values) !== count($attributes) || in_array(null, $values, true)) {
                continue;
            }
            $parts = [];
            foreach ($values as $attribute => $value) {
                if (!isset($labels[$attribute][$value])) {
                    continue 2;
                }
                $parts[] = $labels[$attribute][$value];
            }
            $values = array_map('strval', $values);
            $sku = (string) $child->getSku();
            $combinations[implode(':', array_replace(array_fill_keys(array_keys($attributes), ''), $values))] = true;
            $variants[$id] = [
                'label' => (string) __('%1 (%2)', implode(' · ', $parts), $sku), 'sku' => $sku,
                'attributes' => $values, 'selected' => $values == $selected,
            ];
        }
        $choices = [];
        if (count($combinations) === count($variants)) {
            foreach ($attributes as $id => $attribute) {
                $available = array_fill_keys(array_column(array_column($variants, 'attributes'), $id), true);
                $choices[$id] = [
                    'label' => $attribute['label'],
                    'options' => array_intersect_key($labels[$id], $available)
                ];
            }
        }

        return ['variants' => $variants, 'variantAttributes' => $choices];
    }

    /**
     * Check a submitted custom option value: text within its limit, or one or more of the option's own values.
     *
     * @param mixed $value
     * @param array $option
     * @return bool
     */
    private function validOption(mixed $value, array $option): bool
    {
        if (in_array($option['type'], ['text', 'textarea'], true)) {
            return is_string($value) && mb_check_encoding($value, 'UTF-8') && !str_contains($value, "\0")
                && (!$option['limit'] || mb_strlen($value, 'UTF-8') <= $option['limit']);
        }
        if (in_array($option['type'], ['radio', 'select'], true)) {
            return is_string($value) && isset($option['values'][$value]);
        }
        return is_array($value) && array_is_list($value)
            && count($value) === count(array_filter($value, static fn ($entry): bool =>
                is_string($entry) && isset($option['values'][$entry])))
            && count($value) === count(array_unique($value));
    }

    /**
     * Format an option's price as a signed fee suffix in the quote's currency, or empty when it costs nothing.
     *
     * @param object $option
     * @param Quote $quote
     * @return string
     */
    private function fee(object $option, Quote $quote): string
    {
        $amount = (float) $option->getPrice();
        if (!$amount) {
            return '';
        }
        $value = $option->getPriceType() === 'percent' ? abs($amount) . '%' : $this->currency->convertAndFormat(
            abs($amount),
            false,
            PriceCurrencyInterface::DEFAULT_PRECISION,
            $quote->getStore(),
            $quote->getQuoteCurrencyCode()
        );
        return $amount > 0 ? ' +' . $value : ' −' . $value;
    }

    /**
     * Check that a block is exactly the given class or its interceptor, not a subclass a module swapped in.
     *
     * @param mixed $block
     * @param string $class
     * @return bool
     */
    private function matches(mixed $block, string $class): bool
    {
        return $block instanceof $class && in_array($block::class, [$class, $class . '\\Interceptor'], true);
    }

    /**
     * Find the declared composite configuration for a product type, such as bundle, or null when there is none.
     *
     * @param string $type
     * @return OrderCompositeConfigurationInterface|null
     */
    private function composite(string $type): ?OrderCompositeConfigurationInterface
    {
        return $this->composites[$type] ?? null;
    }
}
