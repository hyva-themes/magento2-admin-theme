<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\BulkInventory;

use Hyva\AdminCompatibility\Model\Grid\ListingInput;
use Magento\Framework\App\Request\Http;

class GridSelection
{
    public function __construct(private readonly ListingInput $listingInput)
    {
    }

    public function prepare(Http $request): ?array
    {
        if ($request->getParam('namespace') !== 'product_listing' || ($query = $this->listingInput->normalise($request)) === null) {
            return null;
        }
        $fields = [['namespace', 'product_listing'], ['filters[placeholder]', 'true']];
        $selected = $request->getParam('selected');
        $excluded = $request->getParam('excluded');
        if (($selected === null) === ($excluded === null)) {
            return null;
        }
        if ($excluded === 'false') {
            $fields[] = ['excluded', 'false'];
        } else {
            $ids = $excluded ?? $selected;
            if (!is_array($ids) || !$ids) {
                return null;
            }
            $name = $excluded === null ? 'selected[]' : 'excluded[]';
            foreach ($ids as $id) {
                if ((!is_int($id) && !is_string($id)) || !ctype_digit((string) $id) || (int) $id < 1) {
                    return null;
                }
                $fields[] = [$name, $id];
            }
        }
        foreach ($query['filters'] as $name => $value) {
            if (is_array($value)) {
                foreach ($value as $part => $bound) {
                    $fields[] = ["filters[$name][$part]", $bound];
                }
            } else {
                $fields[] = ["filters[$name]", $value];
            }
        }
        if ($query['search'] !== '') {
            $fields[] = ['search', $query['search']];
        }

        return ['query' => array_filter(array_intersect_key($query, ['search' => true, 'filters' => true])), 'fields' => $fields];
    }
}
