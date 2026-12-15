<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model;

use Magento\Framework\Controller\Result\Redirect;

/**
 * The URL a redirect result will send the browser to.
 *
 * Framework versions that have Redirect::getUrl() return the URL directly; Magento Open Source and Adobe Commerce
 * 2.4 keep it in a protected property without a getter, so save plugins that inspect where Magento redirects read
 * it through this class.
 */
class RedirectTarget
{
    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Stateless accessor shared by save plugins.
    public static function url(Redirect $result): string
    {
        if (method_exists($result, 'getUrl')) {
            return (string) $result->getUrl();
        }

        $readUrl = \Closure::bind(static fn (Redirect $redirect): mixed => $redirect->url, null, Redirect::class);

        return (string) $readUrl($result);
    }
}
