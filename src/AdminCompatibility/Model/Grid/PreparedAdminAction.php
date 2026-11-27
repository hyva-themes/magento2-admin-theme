<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Backend\App\AbstractAction;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\HttpMethodMap;
use Magento\Framework\App\Route\ConfigInterface;
use Magento\Framework\App\Router\ActionList;

class PreparedAdminAction
{
    public function __construct(
        private readonly UrlInterface $urls,
        private readonly ConfigInterface $routes,
        private readonly ActionList $actions,
        private readonly HttpMethodMap $methods
    ) {
    }

    public function getNavigationUrl(mixed $handler): ?string
    {
        if (!is_string($handler)) {
            return null;
        }
        $literal = '([\'"])([^\s\'"\x5c]+)\1';
        if (preg_match('~\A\s*location\.href\s*=\s*' . $literal . '\s*;?\s*\z~', $handler, $match)
            || preg_match('~\A\s*setLocation\(\s*' . $literal . '\s*\)\s*;?\s*\z~', $handler, $match)
        ) {
            return $match[2];
        }

        return null;
    }

    public function getResource(string $url, string $method): ?string
    {
        if (preg_match('~[\x00-\x20\x7f\\\\%]~', $url)) {
            return null;
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep PHP path and origin parsing for Magento URLs.
        $target = parse_url($url);
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep PHP path and origin parsing for Magento URLs.
        $base = parse_url($this->urls->getBaseUrl());
        if (!$target || !$base || isset($target['user']) || isset($target['pass']) || isset($target['fragment'])
            || $this->origin($target) !== $this->origin($base)
        ) {
            return null;
        }
        $prefix = rtrim($base['path'] ?? '', '/') . '/' . $this->urls->getAreaFrontName() . '/';
        $path = $target['path'] ?? '';
        if (!str_starts_with($path, $prefix) || preg_match('~/(?:\.|\.\.)(?:/|$)~', $path) || !preg_match(
            '~\A[\w-]+/[\w-]+/[\w-]+(?:/[\w-]+/[\w.-]+)*/?\z~D',
            substr($path, strlen($prefix))
        )) {
            return null;
        }

        $segments = explode('/', rtrim(substr($path, strlen($prefix)), '/'));
        [$front, $controller, $action] = $segments;
        $params = array_slice($segments, 3);
        $route = $this->routes->getRouteByFrontName($front, Area::AREA_ADMINHTML);
        $keys = array_filter($params, static fn (int $index): bool => $index % 2 === 0, ARRAY_FILTER_USE_KEY);
        if (!$route || count(array_unique($keys)) !== count($keys) || isset($target['query'])) {
            return null;
        }
        $key = array_search('key', $keys, true);
        if ($this->urls->useSecretKey() && ($key === false || !$this->matchesSecretKey(
            $params[$key + 1],
            $route,
            $front,
            $controller,
            $action,
            $method
        ))) {
            return null;
        }

        foreach ($this->routes->getModulesByFrontName($front, Area::AREA_ADMINHTML) as $module) {
            $class = $this->actions->get($module, Area::AREA_ADMINHTML, $controller, $action);
            if (!$class) {
                continue;
            }
            $resource = is_subclass_of($class, AbstractAction::class) ? $class::ADMIN_RESOURCE : null;
            if (!$resource || $resource === AbstractAction::ADMIN_RESOURCE) {
                return null;
            }
            $map = $this->methods->getMap();
            if (array_intersect($map, class_implements($class)) && !is_subclass_of($class, $map[$method])) {
                return null;
            }
            return $resource;
        }

        return null;
    }

    private function matchesSecretKey(
        string $key,
        string $route,
        string $front,
        string $controller,
        string $action,
        string $method
    ): bool {
        return hash_equals($this->urls->getSecretKey($route, $controller, $action), $key)
            || ($method === 'POST' && $route !== $front
                && hash_equals($this->urls->getSecretKey($front, $controller, $action), $key));
    }

    private function origin(array $url): array
    {
        $scheme = $url['scheme'] ?? '';
        return [$scheme, strtolower($url['host'] ?? ''), $url['port'] ?? ($scheme === 'https' ? 443 : 80)];
    }
}
