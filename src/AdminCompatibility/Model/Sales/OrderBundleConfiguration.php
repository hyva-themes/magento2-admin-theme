<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Bundle\Block\Adminhtml\Catalog\Product\Composite\Fieldset\Bundle;
use Magento\Bundle\Block\Adminhtml\Catalog\Product\Composite\Fieldset\Options\Type as Renderers;
use Magento\Bundle\Model\Product\Type;
use Magento\Catalog\Helper\Product as CatalogProduct;
use Magento\Catalog\Model\Product;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\InputException;
use Magento\Framework\View\LayoutInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;

class OrderBundleConfiguration implements OrderCompositeConfigurationInterface
{
    private const OPTIONS = 'bundle_option';
    private const QUANTITIES = 'bundle_option_qty';
    private const BLOCK = 'product.composite.fieldset.bundle';
    private const RENDERERS = [
        'select' => Renderers\Select::class,
        'radio' => Renderers\Radio::class,
        'multi' => Renderers\Multi::class,
        'checkbox' => Renderers\Checkbox::class,
    ];

    public function __construct(private readonly CatalogProduct $catalog)
    {
    }

    public function fields(): array
    {
        return [self::OPTIONS, self::QUANTITIES];
    }

    public function prepare(Product $product, Quote $quote, LayoutInterface $layout, ?DataObject $saved = null): ?array
    {
        $block = $layout->getBlock(self::BLOCK);
        if (!$this->matches($block, Bundle::class)
            || $block->getTemplate() !== 'Magento_Bundle::product/composite/fieldset/options/bundle.phtml'
            || ($saved && $saved->getBundleOptionsData())
        ) {
            return null;
        }
        $renderers = [];
        foreach (self::RENDERERS as $type => $class) {
            $renderer = $block->getChildBlock($type);
            if (!$this->matches($renderer, $class)
                || $renderer->getTemplate() !== 'Magento_Bundle::product/composite/fieldset/options/type/' . $type . '.phtml'
                || $layout->getChildNames($renderer->getNameInLayout())
            ) {
                return null;
            }
            $renderers[$type] = $renderer;
        }
        if (count($layout->getChildNames(self::BLOCK)) !== count($renderers)) {
            return null;
        }

        $product = clone $product;
        if ($saved) {
            $product->setPreconfiguredValues($saved);
        }
        $block->setProduct($product);
        $configured = [];
        foreach ((array) $saved?->getBundleOption() as $id => $selection) {
            $values = array_filter(array_map('strval', (array) $selection));
            if ($values) {
                $configured[$id] = $values;
            }
        }
        $quantities = (array) $saved?->getBundleOptionQty();
        $options = [];
        foreach ($block->getOptions(true) as $option) {
            $type = (string) $option->getType();
            $id = (int) $option->getId();
            $required = (bool) $option->getRequired();
            if (!isset($renderers[$type])) {
                return null;
            }
            $renderer = $renderers[$type]->setProduct($product)->setOption($option);
            $multiple = in_array($type, ['multi', 'checkbox'], true);
            $fixed = $renderer->showSingle();
            $current = $configured[$id] ?? [];
            $choices = [];
            foreach ($option->getSelections() as $selection) {
                if (!$selection->isSaleable() && !$this->catalog->getSkipSaleableCheck()) {
                    continue;
                }
                $selectionId = (int) $selection->getSelectionId();
                $selected = $fixed || ($saved ? in_array((string) $selectionId, $current, true) : $renderer->isSelected($selection));
                $default = (float) $selection->getSelectionQty() ?: 1.0;
                $editable = !$multiple && (bool) $selection->getSelectionCanChangeQty();
                $quantity = $quantities[$id] ?? null;
                $quantity = is_array($quantity) ? ($quantity[$selectionId] ?? null) : $quantity;
                $title = $multiple
                    ? $renderer->getSelectionQtyTitlePrice($selection, false)
                    : $renderer->getSelectionTitlePrice($selection, false);
                // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode the stock option title for a text label.
                $label = html_entity_decode(strip_tags($title), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $choices[$selectionId] = [
                    'product' => (int) $selection->getId(),
                    'label' => trim((string) preg_replace('/\s+/u', ' ', $label)),
                    'selected' => $selected,
                    'default' => $default,
                    'qty' => $selected && $editable && is_numeric($quantity) && (float) $quantity > 0 ? (float) $quantity : $default,
                    'editable' => $editable,
                ];
            }
            if (($required && !$choices) || array_diff($current, array_keys($choices))) {
                return null;
            }
            if ($choices) {
                $options[$id] = [
                    'label' => (string) $option->getTitle(), 'type' => $type, 'required' => $required,
                    'fixed' => $fixed, 'multiple' => $multiple, 'choices' => $choices,
                ];
            }
        }

        return $options && !array_diff_key($configured, $options) ? $options : null;
    }

    public function payload(array $configuration, array $submitted): array
    {
        $selections = $submitted[self::OPTIONS] ?? [];
        $quantities = $submitted[self::QUANTITIES] ?? [];
        if (!is_array($selections) || !is_array($quantities)
            || array_diff_key($selections, $configuration) || array_diff_key($quantities, $configuration)
        ) {
            throw new InputException(__('The available bundle items changed. Open the configuration again.'));
        }
        $chosen = $units = [];
        foreach ($configuration as $id => $option) {
            $raw = $selections[$id] ?? null;
            if ($raw === null || $raw === '' || $raw === []) {
                if ($option['required'] || isset($quantities[$id])) {
                    throw new InputException(__('Choose an item for %1.', $option['label']));
                }
                continue;
            }
            $multiple = $option['multiple'] && !$option['fixed'];
            $values = $multiple ? $raw : [$raw];
            if (!is_array($values) || !array_is_list($values)) {
                throw new InputException(__('Choose a valid item for %1.', $option['label']));
            }
            $choices = $option['choices'];
            $selected = [];
            foreach ($values as $selectionId) {
                if (!is_string($selectionId) || !isset($choices[$selectionId]) || isset($selected[$selectionId])) {
                    throw new InputException(__('Choose a valid item for %1.', $option['label']));
                }
                $selected[$selectionId] = $choices[$selectionId];
            }
            if (!$multiple) {
                $chosen[$id] = $raw;
            } elseif ($option['type'] === 'checkbox') {
                foreach ($selected as $selectionId => $choice) {
                    $chosen[$id][$choice['product']] = (string) $selectionId;
                }
            } else {
                $chosen[$id] = $raw;
            }
            if (isset($quantities[$id])) {
                $qty = $quantities[$id];
                if ($multiple || !$choices[$raw]['editable']
                    || !is_string($qty) || !preg_match('/\A[0-9]{1,8}(?:\.[0-9]{1,4})?\z/', $qty) || (float) $qty <= 0
                ) {
                    throw new InputException(__('Enter a valid quantity for %1.', $option['label']));
                }
                $units[$id] = $qty;
            }
        }
        if (!$chosen) {
            throw new InputException(__('Choose at least one bundle item.'));
        }
        return [self::OPTIONS => $chosen] + ($units ? [self::QUANTITIES => $units] : []);
    }

    public function acceptsItem(Item $item): bool
    {
        $request = $item->getBuyRequest();
        return $item->getProductType() === Type::TYPE_CODE
            && $item->getOptionByCode('bundle_option_ids') && $item->getOptionByCode('bundle_selection_ids')
            && is_array($request->getBundleOption()) && $request->getBundleOption() && !$request->getBundleOptionsData();
    }

    private function matches(mixed $block, string $class): bool
    {
        return $block instanceof $class && in_array($block::class, [$class, $class . '\\Interceptor'], true);
    }
}
