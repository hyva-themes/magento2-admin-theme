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
 * A category's "Available Product Listing Sort By" (a multiselect) as the Default choice: a toggle per sort option
 * and a star for the default, which is the form's "Default Product Listing Sort By" select. picker.js joins the two
 * only when that select is in the same form and both fields inherit (or override) the configuration alike; otherwise
 * both stay as they are. Both fields still post their own values and "Use Config Settings" flags.
 */
class SortByDefaultChoice implements FieldPresentationInterface
{
    /**
     * @inheritDoc
     */
    public function present(array $configuration): ?array
    {
        if (($configuration['dataScope'] ?? '') !== 'available_sort_by'
            || ($configuration['formElement'] ?? '') !== 'multiselect'
        ) {
            return null;
        }

        return ['toggles' => [
            'default' => 'default_sort_by',
            'heading' => (string) __('Shoppers can sort by'),
            'note' => (string) __('The default shows first. Every shopper can switch.'),
            'first' => (string) __('%1 first'),
            'descriptions' => [
                'position' => (string) __('The order you set in Products'),
                'name' => (string) __('A to Z'),
                'price' => (string) __('Low to high'),
            ],
        ]];
    }
}
