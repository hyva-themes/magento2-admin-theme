<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Ui\Component\Listing\Columns;

class CustomerAddressListingEditor extends ListingEditor
{
    public function translate(Columns $columns, array $items, array $contract): array|false|null
    {
        $config = $columns->getData('config/editorConfig');
        if ($columns->getName() !== 'customer_address_columns'
            || ($config['clientConfig']['saveUrl'] ?? null) !== $this->urls->getUrl('customer/index/inlineEdit')
            || ($config['indexField'] ?? null) !== 'entity_id'
        ) {
            return false;
        }
        foreach ($columns->getChildComponents() as $column) {
            $editor = $column->getData('config/editor');
            if (!$editor) {
                continue;
            }
            if ($column->getName() !== 'telephone' || $editor !== ['editorType' => 'text']) {
                return false;
            }
        }

        return null;
    }
}
