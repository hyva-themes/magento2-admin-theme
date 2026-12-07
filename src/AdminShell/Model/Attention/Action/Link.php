<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\Attention\Action;

use InvalidArgumentException;

/**
 * Opens an admin route (built with the backend URL builder, so it carries the secret key) or an absolute URL.
 */
final class Link implements TargetInterface
{
    /**
     * @param string $route Admin route such as `indexer/indexer/list`; leave empty when $url is given.
     * @param array<string, scalar> $params Route parameters.
     * @param string $url An absolute http(s) URL, or a path starting with `/`, for pages outside the admin router.
     * @param bool $newTab Open in a new tab (adds rel="noopener noreferrer").
     */
    public function __construct(
        public readonly string $route = '',
        public readonly array $params = [],
        public readonly string $url = '',
        public readonly bool $newTab = false
    ) {
        if (($route === '') === ($url === '')) {
            throw new InvalidArgumentException('A Needs attention link needs either a route or a URL.');
        }
        if ($url !== '' && !self::isSafeUrl($url)) {
            throw new InvalidArgumentException(sprintf('Needs attention links must be http(s) URLs, got "%s".', $url));
        }
    }

    // phpcs:ignore Magento2.Functions.StaticFunction -- A pure check shared with the system message adapter.
    public static function isSafeUrl(string $url): bool
    {
        if ($url === '' || str_contains($url, '\\') || preg_match('/[\x00-\x20\x7f]/', $url)) {
            return false;
        }
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            return true;
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Validate the scheme and authority only.
        $parts = parse_url($url);
        return $parts && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass']);
    }
}
