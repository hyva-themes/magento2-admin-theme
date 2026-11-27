<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Controller\Adminhtml\QuickSearch;

use Magento\Backend\App\Action;
use Magento\Backend\App\Area\FrontNameResolver;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Route\ConfigInterface as RouteConfig;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

/**
 * Pinned Quick Search results are kept in the browser without the admin secret key, which belongs to one
 * session. This signs them again for the current session, so a pin keeps working after the next sign-in.
 */
class Pins extends Action implements HttpPostActionInterface
{
    private const LIMIT = 24;
    private const SEGMENT = '/\A[A-Za-z0-9_-]{1,64}\z/';

    public function __construct(
        Action\Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly FrontNameResolver $frontNameResolver,
        private readonly RouteConfig $routeConfig
    ) {
        parent::__construct($context);
    }

    protected function _isAllowed(): bool
    {
        return $this->_auth->isLoggedIn();
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create()->setHeader('Cache-Control', 'private, no-store', true);
        $urls = $this->getRequest()->getPostValue('urls');
        if (!is_array($urls) || count($urls) > self::LIMIT) {
            return $result->setHttpResponseCode(400)->setData(['urls' => []]);
        }

        return $result->setData(['urls' => array_map(
            fn ($url): ?string => is_string($url) && strlen($url) <= 2048 ? $this->sign($url) : null,
            array_values($urls)
        )]);
    }

    private function sign(string $url): ?string
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Validate the original authority and encoded path before rebuilding the admin URL.
        $parts = parse_url($url);
        $host = $this->getRequest()->getHttpHost(false);
        if ($parts === false || !isset($parts['path']) || (isset($parts['host']) && strcasecmp($parts['host'], $host) !== 0)
            || isset($parts['user']) || isset($parts['pass'])
        ) {
            return null;
        }

        $segments = array_values(array_filter(explode('/', $parts['path']), 'strlen'));
        if (($segments[0] ?? null) === 'index.php') {
            array_shift($segments);
        }
        if (array_shift($segments) !== $this->frontNameResolver->getFrontName(true) || count($segments) < 3) {
            return null;
        }

        [$frontName, $controller, $action] = array_splice($segments, 0, 3);
        $route = $this->routeConfig->getRouteByFrontName($frontName, 'adminhtml');
        if (!$route || !preg_match(self::SEGMENT, $controller) || !preg_match(self::SEGMENT, $action)) {
            return null;
        }

        $params = [];
        foreach (array_chunk($segments, 2) as $pair) {
            [$name, $value] = $pair + [1 => ''];
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode a path segment without treating plus as a space.
            $value = rawurldecode($value);
            if (!preg_match(self::SEGMENT, $name) || strlen($value) > 256) {
                return null;
            }
            if (!in_array($name, ['key', 'form_key'], true)) {
                $params[$name] = $value;
            }
        }

        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Use PHP query parsing to retain Magento request array semantics.
        parse_str($parts['query'] ?? '', $query);
        $query = array_filter(
            array_diff_key($query, ['key' => true, 'form_key' => true]),
            static fn ($value): bool => is_scalar($value) || is_array($value)
        );
        if ($query) {
            $params['_query'] = $query;
        }

        return $this->_backendUrl->getUrl($route . '/' . $controller . '/' . $action, $params);
    }
}
