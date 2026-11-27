<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;

class LegacyFrame
{
    public const PARAM = 'hyva_admin_config_frame';
    public const EDIT = 'adminhtml/system_config/edit';

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Observers and plugins share this request-only frame check.
    public static function isRequested(RequestInterface $request): bool
    {
        return in_array($request->getParam(self::PARAM), ['1', 1], true)
            || ($request instanceof Http && $request->getHeader('Sec-Fetch-Dest') === 'iframe');
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Configuration redirect and URL plugins share this URL transformation.
    public static function addMarker(string $url): string
    {
        [$path, $fragment] = array_pad(explode('#', $url, 2), 2, null);
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep PHP query handling for duplicates and encoded parameters.
        parse_str((string) parse_url($path, PHP_URL_QUERY), $query);
        if (($query[self::PARAM] ?? null) !== '1') {
            $path .= (str_contains($path, '?') ? '&' : '?') . self::PARAM . '=1';
        }

        return $fragment === null ? $path : $path . '#' . $fragment;
    }
}
