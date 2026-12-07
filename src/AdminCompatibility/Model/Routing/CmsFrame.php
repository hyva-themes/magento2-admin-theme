<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Magento\Framework\App\RequestInterface;

class CmsFrame
{
    public const PARAM = 'hyva_admin_cms_frame';

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- The page builder and layout observers use the same frame routing check.
    public static function kind(RequestInterface $request): ?string
    {
        return match ($request->getFullActionName()) {
            // Adobe Commerce's Magento_VersionsCms serves the CMS page routes from its own adminhtml controllers.
            'cms_page_edit', 'adminhtml_cms_page_edit' => 'page',
            'cms_block_edit' => 'block',
            default => null,
        };
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- The layout observer and routing model share this request-only check.
    public static function isRequested(RequestInterface $request): bool
    {
        return in_array($request->getParam(self::PARAM), ['1', 1], true);
    }
}
