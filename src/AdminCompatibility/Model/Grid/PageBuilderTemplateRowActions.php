<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

class PageBuilderTemplateRowActions extends RowActions
{
    public function prepare(array $columns, array $rows): ?array
    {
        foreach ($rows as &$row) {
            if (($row['actions']['delete']['__disableTmpl'] ?? null) === true) {
                unset($row['actions']['delete']['__disableTmpl']);
            }
            if (($row['actions']['delete']['confirm']['__disableTmpl'] ?? null) === true) {
                unset($row['actions']['delete']['confirm']['__disableTmpl']);
            }
        }
        unset($row);

        return parent::prepare($columns, $rows);
    }
}
