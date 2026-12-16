<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Laminas\Uri\Uri;
use Magento\Backend\App\AbstractAction;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\HttpMethodMap;
use Magento\Framework\App\Route\ConfigInterface;
use Magento\Framework\App\Router\ActionList;

class PreparedAdminAction
{
    private array $controllerResources = [];

    public function __construct(
        private readonly UrlInterface $urls,
        private readonly ConfigInterface $routes,
        private readonly ActionList $actions,
        private readonly HttpMethodMap $methods,
        private readonly array $getResources = [],
        private readonly array $dynamicResources = []
    ) {
    }

    public function getNavigationUrl(mixed $handler): ?string
    {
        if (!is_string($handler)) {
            return null;
        }
        // JSON-encoded Magento URLs may escape forward slashes.
        $handler = str_replace('\/', '/', trim($handler));
        $literal = '([\'"])([^\s\'"\x5c]+)\1';
        $location = '(?:window\.|document\.)?location';
        if (preg_match('~\A' . $location . '(?:\.href)?\s*=\s*' . $literal . '\s*;?\z~', $handler, $match)
            || preg_match('~\A(?:setLocation|' . $location . '\.assign)\(\s*'
                . $literal . '\s*\)\s*;?\z~', $handler, $match)
        ) {
            return $match[2];
        }

        return null;
    }

    /**
     * The URL, resource and prompt of a deleteConfirm() handler, or null when it is not one posting to an admin action.
     *
     * With $atDispatch (a control Magento shows to every user), a controller that authorises itself at dispatch is
     * accepted with a null resource (adminTarget()); otherwise it is rejected.
     *
     * @param mixed $handler
     * @param string|null $buttonResource
     * @param bool $atDispatch
     * @return array|null
     */
    public function confirmedPost(mixed $handler, ?string $buttonResource = null, bool $atDispatch = false): ?array
    {
        if (!is_string($handler) || !preg_match(
            '~\AdeleteConfirm\(\s*(.+),\s*\{\s*data\s*:\s*\{\s*\}\s*\}\s*\)\s*;?\z~sD',
            trim($handler),
            $match
        )) {
            return null;
        }
        $args = json_decode('[' . $match[1] . ']', true);
        if (!is_array($args) || count($args) !== 2 || !is_string($args[0]) || trim($args[0]) === ''
            || !is_string($args[1]) || !($target = $this->adminTarget($args[1], 'POST', $buttonResource))
            || ($target['resource'] === null && !$atDispatch)
        ) {
            return null;
        }
        return ['url' => $args[1], 'resource' => $target['resource'], 'postMessage' => $args[0]];
    }

    /**
     * An ordinary toolbar link may point to documentation or to a signed admin GET.
     *
     * With $atDispatch, as for confirmedPost().
     *
     * @param string $url
     * @param string|null $buttonResource
     * @param bool $atDispatch
     * @return array|null
     */
    public function toolbarLink(string $url, ?string $buttonResource = null, bool $atDispatch = false): ?array
    {
        if (preg_match('~[\x00-\x20\x7f\\\\]|%(?:0[0-9a-f]|1[0-9a-f]|7f)~i', $url)
            || !filter_var($url, FILTER_VALIDATE_URL)
        ) {
            return null;
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Compare the URL with the configured admin origin.
        $target = parse_url($url);
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Compare the URL with the configured admin origin.
        $base = parse_url($this->urls->getBaseUrl());
        if (!$target || !$base || !in_array($target['scheme'] ?? '', ['https', 'http'], true)
            || isset($target['user']) || isset($target['pass'])
        ) {
            return null;
        }
        if (strcasecmp(rtrim($target['host'], '.'), rtrim($base['host'], '.')) !== 0) {
            return ['url' => $url, 'resource' => $buttonResource];
        }
        if (isset($target['query'])) {
            $parameters = (new Uri())->setQuery($target['query'])->getQueryAsArray();
            if (array_intersect_key($parameters, array_flip(['key', 'form_key', 'route', 'controller', 'action']))) {
                return null;
            }
        }
        $pathUrl = substr($url, 0, strcspn($url, '?#'));
        $target = $this->adminTarget($pathUrl, 'GET', $buttonResource);
        return $target !== null && ($target['resource'] !== null || $atDispatch)
            ? ['url' => $url, 'resource' => $target['resource']] : null;
    }

    public function getResource(string $url, string $method, ?string $buttonResource = null): ?string
    {
        return $this->adminTarget($url, $method, $buttonResource)['resource'] ?? null;
    }

    /**
     * Resolve a URL to the admin controller it calls, for a control Magento itself shows to every user.
     *
     * Null when the URL is not a same-origin admin URL with a valid secret key whose route and controller class exist
     * and accept $method. Otherwise ['url' => $url, 'resource' => ...]: the ACL resource that hides the control from
     * users without it, or null when the controller keeps the default ADMIN_RESOURCE and authorises in _isAllowed()
     * (and no dynamicResources entry names it). Nothing can be read statically then, so the controller decides on
     * dispatch, as it does under Magento's own grid. Use getResource() where the resource must authorise work itself.
     *
     * @param string $url
     * @param string $method
     * @param string|null $buttonResource
     * @return array{url: string, resource: string|null}|null
     */
    public function adminTarget(string $url, string $method, ?string $buttonResource = null): ?array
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

        $key = "$method/$front/$controller/$action";
        if (!array_key_exists($key, $this->controllerResources)) {
            $this->controllerResources[$key] = $this->controllerResource($front, $controller, $action, $method);
        }
        $resource = $this->controllerResources[$key];
        if ($resource === null) {
            return null;
        }
        if ($resource === AbstractAction::ADMIN_RESOURCE) {
            // Some GET controllers determine their resource at dispatch. Magento gates their buttons separately.
            $buttonResource ??= $this->getResources["$front/$controller/$action"] ?? null;
            $resource = $method === 'GET' && $buttonResource !== null && $buttonResource !== $resource
                && preg_match('/\A[A-Za-z0-9]+_[A-Za-z0-9_]+::[A-Za-z0-9_]+\z/', $buttonResource)
                ? $buttonResource : null;
        }
        return ['url' => $url, 'resource' => $resource];
    }

    private function controllerResource(string $front, string $controller, string $action, string $method): ?string
    {
        foreach ($this->routes->getModulesByFrontName($front, Area::AREA_ADMINHTML) as $module) {
            $class = $this->actions->get($module, Area::AREA_ADMINHTML, $controller, $action);
            if (!$class) {
                continue;
            }
            $resource = is_subclass_of($class, AbstractAction::class) ? $class::ADMIN_RESOURCE : null;
            if (!$resource) {
                return null;
            }
            $map = $this->methods->getMap();
            if (array_intersect($map, class_implements($class)) && !is_subclass_of($class, $map[$method])) {
                return null;
            }
            return $this->resourceForController($class, $method) ?? $resource;
        }

        return null;
    }

    /** @param class-string<AbstractAction> $class */
    public function resourceForController(string $class, string $method): ?string
    {
        $resource = $class::ADMIN_RESOURCE;
        if ($resource !== AbstractAction::ADMIN_RESOURCE) {
            return $resource;
        }
        $resources = $this->dynamicResources[$method] ?? [];
        if (!$resources) {
            return null;
        }
        $class = (new \ReflectionClass($class))->getName();
        $parent = get_parent_class($class);
        if ($parent && $class === $parent . '\\Interceptor') {
            $class = $parent;
        }
        $resource = $resources[$class] ?? null;
        return is_string($resource) && $resource !== AbstractAction::ADMIN_RESOURCE
            && preg_match('/\A[A-Za-z0-9]+_[A-Za-z0-9_]+::[A-Za-z0-9_]+\z/', $resource) ? $resource : null;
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
