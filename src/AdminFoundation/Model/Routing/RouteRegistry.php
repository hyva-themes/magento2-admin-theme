<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Routing;

use Magento\Framework\ObjectManagerInterface;

class RouteRegistry
{
    public function __construct(
        private readonly ObjectManagerInterface $objects,
        private readonly array $routes = []
    ) {
    }

    public function hasCapability(string $action): bool
    {
        return isset($this->routes[$action]['capability']) || isset($this->routes[$action]['resource']);
    }

    public function capability(string $action): RouteCapabilityInterface|ThemeRouteCapabilityInterface|string|null
    {
        $route = $this->routes[$action] ?? [];
        return isset($route['capability']) ? $this->objects->get($route['capability']) : ($route['resource'] ?? null);
    }

    /**
     * The capability's class or virtual type name for the action, without building it.
     */
    public function capabilityClass(string $action): ?string
    {
        return $this->routes[$action]['capability'] ?? null;
    }

    public function layout(string $action): ?string
    {
        return $this->replacementLayout($action) ?? $this->routes[$action]['layout'] ?? null;
    }

    public function replacementLayout(string $action): ?string
    {
        return $this->routes[$action]['replacementLayout'] ?? null;
    }
}
