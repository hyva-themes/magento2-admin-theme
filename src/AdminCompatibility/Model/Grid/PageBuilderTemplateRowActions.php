<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

class PageBuilderTemplateRowActions implements ListingActionAdapterInterface
{
    public function supports(string $namespace, string $name, array $action): bool
    {
        return $namespace === 'pagebuilder_template_grid' && $name === 'delete';
    }

    public function translate(array $action, array $row): ?array
    {
        if (($action['__disableTmpl'] ?? null) === true) {
            unset($action['__disableTmpl']);
        }
        if (($action['confirm']['__disableTmpl'] ?? null) === true) {
            unset($action['confirm']['__disableTmpl']);
        }
        return $action;
    }
}
