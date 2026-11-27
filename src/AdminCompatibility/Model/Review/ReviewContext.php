<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Review;

use Magento\Framework\App\Request\Http;

class ReviewContext
{
    public static function read(Http $request, bool $creating = false): ?array
    {
        $params = [];
        foreach ($creating ? ['product_id', 'store'] : ['id', 'productId', 'customerId'] as $name) {
            $raw = $request->getParam($name);
            if ($raw === null && $name !== 'id') {
                continue;
            }
            $id = filter_var($raw, FILTER_VALIDATE_INT);
            if ($id === false || ($name === 'store' ? $id < 0 : $id < 1)) {
                return null;
            }
            $params[$name] = $id;
        }
        $ret = $request->getParam('ret');
        if ($ret === 'pending') {
            $params['ret'] = $ret;
        } elseif (!in_array($ret, [null, 'index'], true)) {
            return null;
        }

        return $params;
    }
}
