<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Magento\Framework\Phrase;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Store\Ui\Component\Listing\Column\Store as StoreColumn;

class Store implements TextAdapterInterface
{
    public function supports(UiComponentInterface $column): bool
    {
        $config = $column->getData('config');

        return $column instanceof StoreColumn
            && ($config['component'] ?? null) === 'Magento_Ui/js/grid/columns/column'
            && ($config['bodyTmpl'] ?? null) === 'ui/grid/cells/html';
    }

    public function normalise(mixed $value): ?string
    {
        if ($value === null || $value instanceof Phrase) {
            return (string) $value;
        }
        if (!is_string($value)) {
            return null;
        }

        $labels = [];
        foreach (preg_split('~<br\s*/?>~i', $value, -1, PREG_SPLIT_NO_EMPTY) as $label) {
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode Magento markup before rendering it as plain text.
            $label = html_entity_decode($label, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $label = trim(preg_replace('/\s+/u', ' ', $label) ?? $label);
            if ($label !== '') {
                $labels[] = $label;
            }
        }

        return implode(' / ', $labels);
    }
}
