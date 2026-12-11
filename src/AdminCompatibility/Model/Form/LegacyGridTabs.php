<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminCompatibility\Model\Grid\LegacyGrid;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\Grid\PreparedAdminAction;
use Hyva\AdminCompatibility\Model\Grid\SourceInterface;
use Magento\Backend\Block\Widget\Grid;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Route\ConfigInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\Text\ListText;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\LayoutInterface;

/**
 * Ajax tabs of discovered PHP forms that only show a grid (Email Reminders' and Customer Segments' matched
 * customers), declared in etc/adminhtml/di.xml by the route the tab loads, with the grid block that route prints.
 *
 * The grid is read with LegacyGrid and shown below the native form by the native grid listing (this class is its
 * source); its filters, sorting and pages reload it from the form's own page. A tab that is not declared, or a grid
 * LegacyGrid cannot read, keeps the original page.
 */
class LegacyGridTabs implements SourceInterface
{
    public const HANDLE = 'hyva_admin_discovered_legacy_form_grid';

    private array $grid = [];
    private string $label = '';
    private string $route = '';

    /**
     * @param array<string, array{block?: string, handle?: string, name?: string, wrappers?: string[], params?: string[]}> $tabs
     *        keyed by the tab's route (front name/controller/action): the grid block class the route prints, or the
     *        layout handle and block name of its grid with the blocks that only wrap it, and the route parameters the
     *        tab URL carries
     */
    public function __construct(
        private readonly LegacyGrid $grids,
        private readonly PreparedAdminAction $actions,
        private readonly AuthorizationInterface $authorization,
        private readonly Http $request,
        private readonly UrlInterface $urls,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly ConfigInterface $routes,
        private readonly array $tabs = []
    ) {
    }

    /**
     * The section for a declared ajax grid tab, or null when it is not declared.
     *
     * @throws LegacyFormRejected
     */
    public function translate(LayoutInterface $layout, string $url, string $label, array $context): ?array
    {
        $route = $this->route($url);
        $declaration = $route !== null ? ($this->tabs[$route['path']] ?? null) : null;
        if (!is_array($declaration) || (!is_string($declaration['block'] ?? null) && !is_string($declaration['handle'] ?? null))) {
            return null;
        }
        $reject = static fn (string $detail): LegacyFormRejected => new LegacyFormRejected(
            'form.legacy.tab_grid',
            $context + ['detail' => $detail]
        );
        if ($this->grid !== []) {
            throw $reject('second_grid');
        }
        $resource = $this->actions->getResource($url, 'GET');
        if ($resource === null || !$this->authorization->isAllowed($resource)) {
            throw $reject('controller');
        }
        $params = array_intersect_key($route['params'], array_flip((array) ($declaration['params'] ?? [])));
        if (count($params) !== count($route['params'])) {
            throw $reject('params');
        }
        $page = $this->request->getRouteName() . '/' . $this->request->getControllerName() . '/' . $this->request->getActionName();
        $pageParams = $this->pageParams();
        // The grid is built and read as the tab's own route would, so the URLs it builds (exports) are the tab's.
        $prepared = $this->asRoute($route['path'], $params, function () use ($layout, $declaration, $params, $reject): ?array {
            $grid = $this->grid($layout, $declaration);
            if (!$grid instanceof Grid) {
                throw $reject('block');
            }
            // The native listing reloads the grid from the form's page, not from the tab's ajax route.
            $grid->setUseAjax(false);
            // Its export links go to the tab's route with the tab's parameters.
            return $this->grids->prepare($grid, $this->request, $params);
        });
        if ($prepared === null) {
            throw $reject('grid');
        }
        $this->grid = ['routeParams' => $pageParams] + $prepared;
        $this->label = $label;
        $this->route = $page;

        return ['groups' => [], 'hidden' => [], 'handles' => ['hyva_admin_native_grid', self::HANDLE]];
    }

    private function grid(LayoutInterface $layout, array $declaration): mixed
    {
        if (isset($declaration['block'])) {
            return class_exists($declaration['block']) ? $layout->createBlock($declaration['block']) : null;
        }
        $name = $declaration['name'] ?? null;
        $theme = method_exists($layout->getUpdate(), 'getTheme') ? $layout->getUpdate()->getTheme() : null;
        if (!is_string($name) || $theme === null) {
            return null;
        }
        $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_legacy_grid_tab']);
        $update->load([$declaration['handle']]);
        // The blocks around the grid (a grid container adds its buttons to Magento's shared button list) only hold it.
        foreach ((array) ($declaration['wrappers'] ?? []) as $wrapper) {
            if (is_string($wrapper) && preg_match('/\A[\w.-]+\z/', $wrapper)) {
                $update->addUpdate('<referenceBlock name="' . $wrapper . '" class="' . ListText::class . '" template=""/>');
            }
        }
        $tabLayout = $this->layouts->create(['cacheable' => false]);
        $tabLayout->prepare($update);
        return $tabLayout->getBlock($name);
    }

    /**
     * Run with the request routed as the tab's URL: its route names and its parameters.
     */
    private function asRoute(string $path, array $params, callable $run): mixed
    {
        [$front, $controller, $action] = explode('/', $path);
        $before = [$this->request->getRouteName(), $this->request->getControllerName(), $this->request->getActionName()];
        $routeName = $this->routes->getRouteByFrontName($front, Area::AREA_ADMINHTML);
        $original = array_intersect_key($this->request->getParams(), $params) + array_fill_keys(array_keys($params), null);
        $this->request->setRouteName((string) $routeName)->setControllerName($controller)->setActionName($action);
        $this->request->setParams($params);
        try {
            return $run();
        } finally {
            [$route, $controllerName, $actionName] = $before;
            $this->request->setRouteName($route)->setControllerName($controllerName)->setActionName($actionName);
            $this->request->setParams($original);
        }
    }

    public function getGrid(): array
    {
        return $this->grid;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getPageRoute(): string
    {
        return $this->route;
    }

    /**
     * The form page's own parameters (the record ID), which the grid's links keep.
     *
     * @return array<string, string>
     */
    private function pageParams(): array
    {
        $params = [];
        foreach ($this->request->getUserParams() as $key => $value) {
            if (is_string($key) && is_scalar($value) && !in_array($key, ['key', 'form_key'], true)) {
                $params[$key] = (string) $value;
            }
        }
        return $params;
    }

    /**
     * @return array{path: string, params: array<string, string>}|null
     */
    private function route(string $url): ?array
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Read the path of a Magento admin URL.
        $path = (string) parse_url($url, PHP_URL_PATH);
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Read the path of a Magento admin URL.
        $prefix = rtrim((string) parse_url($this->urls->getBaseUrl(), PHP_URL_PATH), '/') . '/' . $this->urls->getAreaFrontName() . '/';
        if (!str_starts_with($path, $prefix) || !preg_match(
            '~\A([\w-]+)/([\w-]+)/([\w-]+)((?:/[\w-]+/[\w.-]+)*)/?\z~',
            substr($path, strlen($prefix)),
            $match
        )) {
            return null;
        }
        $pairs = array_values(array_filter(explode('/', $match[4]), 'strlen'));
        $params = [];
        $pairCount = count($pairs);
        for ($i = 0; $i + 1 < $pairCount; $i += 2) {
            if ($pairs[$i] !== 'key') {
                $params[$pairs[$i]] = $pairs[$i + 1];
            }
        }
        return ['path' => $match[1] . '/' . $match[2] . '/' . $match[3], 'params' => $params];
    }
}
