<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Magento\Framework\App\RequestInterface;

final class CmsFrame
{
    public const PARAM = 'hyva_admin_cms_frame';

    public static function kind(RequestInterface $request): ?string
    {
        return match ($request->getFullActionName()) {
            'cms_page_edit' => 'page',
            'cms_block_edit' => 'block',
            default => null,
        };
    }

    public static function isRequested(RequestInterface $request): bool
    {
        return in_array($request->getParam(self::PARAM), ['1', 1], true);
    }
}
