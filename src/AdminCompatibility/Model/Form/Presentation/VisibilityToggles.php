<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form\Presentation;

use Hyva\AdminCompatibility\Model\Form\FieldPresentationInterface;

/**
 * A product's Visibility as two toggles, Catalog and Search, behind the Default choice button (no default star).
 * Magento's four values are the four combinations; the select stays the posted field. Any other option list keeps the
 * normal select.
 */
class VisibilityToggles implements FieldPresentationInterface
{
    // Magento\Catalog\Model\Product\Visibility: which toggles are on for each value.
    private const VALUES = ['1' => [], '2' => ['catalog'], '3' => ['search'], '4' => ['catalog', 'search']];

    /**
     * @inheritDoc
     */
    public function present(array $configuration): ?array
    {
        if (($configuration['dataScope'] ?? '') !== 'visibility'
            || ($configuration['formElement'] ?? '') !== 'select'
        ) {
            return null;
        }
        $values = [];
        foreach ((array) ($configuration['options'] ?? []) as $option) {
            if (!is_array($option) || !isset($option['value']) || !is_scalar($option['value'])) {
                return null;
            }
            $values[] = (string) $option['value'];
        }
        sort($values);
        if ($values !== array_map('strval', array_keys(self::VALUES))) {
            return null;
        }

        return ['toggles' => [
            'heading' => (string) __('Shoppers find it in'),
            'none' => (string) __('Not visible individually'),
            'note' => (string) __('Both off: sold only as a variant of another product.'),
            'rows' => [
                ['key' => 'catalog', 'label' => (string) __('Catalog'), 'description' => (string) __('Category pages')],
                ['key' => 'search', 'label' => (string) __('Search'), 'description' => (string) __('Search results')],
            ],
            'values' => self::VALUES,
        ]];
    }
}
