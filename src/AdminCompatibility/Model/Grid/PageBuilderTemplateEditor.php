<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Ui\Component\Listing\Columns;

class PageBuilderTemplateEditor extends ListingEditor
{
    public function translate(Columns $columns, array $items, array $contract): array|false|null
    {
        $column = $columns->getChildComponents()['created_for'] ?? null;
        $config = $column?->getData('config') ?? [];
        if ($columns->getData('config/editorConfig') === null
            && ($config['component'] ?? '') === 'Magento_Ui/js/grid/columns/select'
            && ($config['editor'] ?? null) === ['editorType' => 'select']
        ) {
            // The stock grid declares a field editor without enabling inline editing.
            unset($config['editor']);
            $column->setData('config', $config);
        }

        return parent::translate($columns, $items, $contract);
    }
}
