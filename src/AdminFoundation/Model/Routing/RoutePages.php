<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Routing;

use Magento\Framework\App\Request\Http;
use Magento\Framework\ObjectManager\ConfigInterface;
use Magento\Framework\ObjectManagerInterface;

/**
 * Finds the page classes whose hooks run for the current action: the action's registered capability when it
 * implements PageHooksInterface, then any class listed for the action in $pages (for a page that also handles an
 * action registered to another class). Nothing is built for an action without one.
 */
class RoutePages
{
    private array $accepts = [];

    /**
     * @param array<string, string[]> $pages lower-case full action name => page classes
     */
    public function __construct(
        private readonly Http $request,
        private readonly RouteRegistry $registry,
        private readonly ObjectManagerInterface $objects,
        private readonly ConfigInterface $config,
        private readonly array $pages = []
    ) {
    }

    /**
     * The page objects that have plugin method $method for $subject on the current action.
     *
     * @return object[]
     */
    public function for(string $method, object $subject): array
    {
        $action = strtolower((string) $this->request->getFullActionName());
        $classes = [$this->registry->capabilityClass($action), ...array_values($this->pages[$action] ?? [])];
        $pages = [];
        foreach (array_unique(array_filter($classes)) as $class) {
            if (!is_a($this->config->getInstanceType($class), PageHooksInterface::class, true)) {
                continue;
            }
            $page = $this->objects->get($class);
            if ($this->accepts($page, $method, $subject)) {
                $pages[] = $page;
            }
        }

        return $pages;
    }

    /**
     * Whether the page has the plugin method and its subject parameter takes $subject (PageFactory and ResultFactory
     * share the method name create).
     */
    private function accepts(object $page, string $method, object $subject): bool
    {
        $key = $page::class . '::' . $method . '::' . $subject::class;
        if (!isset($this->accepts[$key])) {
            $accepts = method_exists($page, $method);
            if ($accepts) {
                $type = ((new \ReflectionMethod($page, $method))->getParameters()[0] ?? null)?->getType();
                $names = match (true) {
                    $type instanceof \ReflectionNamedType => [$type->getName()],
                    $type instanceof \ReflectionUnionType => array_map(
                        static fn (\ReflectionNamedType $named): string => $named->getName(),
                        $type->getTypes()
                    ),
                    default => [],
                };
                $accepts = !$names || array_filter($names, static fn (string $name): bool => $subject instanceof $name);
            }
            $this->accepts[$key] = (bool) $accepts;
        }

        return $this->accepts[$key];
    }
}
